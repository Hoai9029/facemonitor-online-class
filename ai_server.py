"""
ai_server.py - FastAPI AI Backend cho Hệ thống Giám sát Tập trung & Điểm danh Sinh viên.
Chạy độc lập trên http://127.0.0.1:8000, kết nối trực tiếp MySQL (XAMPP) và stream MJPEG cho giao diện PHP.
"""
import os
import sys
import json
import time
import threading
from datetime import datetime
from typing import Optional

import cv2
import numpy as np
import pymysql
import onnxruntime as ort
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import StreamingResponse
from pydantic import BaseModel
from insightface.app import FaceAnalysis

# ---------- Đường dẫn & cấu hình ----------
BASE_DIR = os.path.dirname(os.path.abspath(__file__))
DATABASE_JSON = os.path.join(BASE_DIR, "database.json")
ONNX_PATH = os.path.join(BASE_DIR, "models", "headpose.onnx")
EVIDENCE_DIR = os.path.join(BASE_DIR, "web", "uploads", "evidence")
os.makedirs(EVIDENCE_DIR, exist_ok=True)

DB_CONFIG = {
    "host": "127.0.0.1",
    "port": 3306,
    "user": "root",
    "password": "",
    "database": "face_monitor",
    "charset": "utf8mb4",
    "cursorclass": pymysql.cursors.DictCursor,
    "autocommit": True,
}


def get_db():
    return pymysql.connect(**DB_CONFIG)


# ---------- Khởi tạo mô hình AI ----------
CO_GPU = "CUDAExecutionProvider" in ort.get_available_providers()
if CO_GPU and hasattr(ort, "preload_dlls"):
    ort.preload_dlls()

CO_ONNX = os.path.exists(ONNX_PATH)
ALLOWED_MODULES = ["detection", "recognition", "landmark_2d_106"] + (
    [] if CO_ONNX else ["landmark_3d_68"]
)

face_app = FaceAnalysis(
    name="buffalo_l",
    allowed_modules=ALLOWED_MODULES,
    providers=(["CUDAExecutionProvider"] if CO_GPU else []) + ["CPUExecutionProvider"],
)
face_app.prepare(ctx_id=0 if CO_GPU else -1, det_size=(640, 640))

head_pose = None
if CO_ONNX:
    sys.path.insert(0, os.path.join(BASE_DIR, "models"))
    from head_pose_onnx import HeadPose
    head_pose = HeadPose(ONNX_PATH, gpu=CO_GPU)

print(f"[AI] InsightFace: {'GPU' if CO_GPU else 'CPU'} | HeadPose: {'headpose.onnx' if head_pose else 'InsightFace fallback'}")


# ---------- Bộ nhớ trạng thái hệ thống ----------
class MonitorState:
    def __init__(self):
        self.lock = threading.Lock()
        self.camera_active = False
        self.cap: Optional[cv2.VideoCapture] = None
        self.thread: Optional[threading.Thread] = None

        self.latest_raw_frame: Optional[np.ndarray] = None
        self.latest_jpeg: Optional[bytes] = None
        self.fps: float = 0.0

        # Dữ liệu sinh viên từ MySQL
        self.students: list[dict] = []
        self.embeddings: Optional[np.ndarray] = None

        # Cấu hình ngưỡng
        self.settings = {
            "cosine_threshold": 0.45,
            "yaw_threshold": 30.0,
            "pitch_threshold": 20.0,
            "distract_seconds": 2.0,
            "attendance_confirm_seconds": 1.0,
        }

        # Phiên giám sát hiện tại
        self.session_id: Optional[int] = None
        self.session_class_id: Optional[int] = None
        self.session_subject: str = ""
        self.session_start: Optional[str] = None

        # Mốc nhìn thẳng: student_id -> (pitch0, yaw0)
        self.baseline: dict[str, tuple[float, float]] = {}

        # Theo dõi từng sinh viên trong phiên
        self.seen_streak: dict[str, float] = {}       # student_id -> thời điểm bắt đầu thấy liên tục
        self.checked_in: dict[str, dict] = {}         # student_id -> info điểm danh & focus/distract
        self.distract_state: dict[str, dict] = {}     # student_id -> trạng thái vi phạm đang diễn ra
        self.last_frame_faces: list[dict] = []        # danh sách mặt trong frame mới nhất
        self.recent_violations: list[dict] = []       # 15 vi phạm gần nhất trong phiên
        self.last_flush_ts: float = time.time()

    def seed_from_database_json(self):
        """Nếu bảng students đang trống và có database.json cũ thì tự nhập sang MySQL."""
        if not os.path.exists(DATABASE_JSON):
            return
        try:
            conn = get_db()
            with conn.cursor() as cur:
                cur.execute("SELECT COUNT(*) AS c FROM students")
                if cur.fetchone()["c"] > 0:
                    conn.close()
                    return
                cur.execute("SELECT id FROM classes ORDER BY id ASC LIMIT 1")
                row = cur.fetchone()
                default_class_id = row["id"] if row else None

                with open(DATABASE_JSON, "r", encoding="utf-8") as f:
                    legacy = json.load(f)
                for s in legacy:
                    sid = str(s.get("student_id", "")).strip()
                    name = str(s.get("name", "")).strip()
                    emb = s.get("embedding")
                    if sid and name and emb:
                        cur.execute(
                            """
                            INSERT IGNORE INTO students (student_id, full_name, class_id, embedding)
                            VALUES (%s, %s, %s, %s)
                            """,
                            (sid, name, default_class_id, json.dumps(emb)),
                        )
            conn.close()
        except Exception as e:
            print(f"[AI] Lỗi seed database.json: {e}")

    def reload_from_db(self):
        """Tải lại danh sách sinh viên và cấu hình ngưỡng từ MySQL."""
        conn = get_db()
        try:
            with conn.cursor() as cur:
                cur.execute("SELECT * FROM settings WHERE id = 1")
                st = cur.fetchone()
                if st:
                    with self.lock:
                        self.settings = {
                            "cosine_threshold": float(st["cosine_threshold"]),
                            "yaw_threshold": float(st["yaw_threshold"]),
                            "pitch_threshold": float(st["pitch_threshold"]),
                            "distract_seconds": float(st["distract_seconds"]),
                            "attendance_confirm_seconds": float(st["attendance_confirm_seconds"]),
                        }

                cur.execute(
                    """
                    SELECT s.student_id, s.full_name, s.class_id, s.embedding,
                           c.class_code, c.class_name
                    FROM students s
                    LEFT JOIN classes c ON c.id = s.class_id
                    ORDER BY s.student_id
                    """
                )
                rows = cur.fetchall()
                students = []
                embs = []
                for r in rows:
                    try:
                        vec = np.array(json.loads(r["embedding"]), dtype=np.float32)
                        norm = np.linalg.norm(vec)
                        if norm > 0:
                            vec = vec / norm
                            students.append({
                                "student_id": r["student_id"],
                                "full_name": r["full_name"],
                                "class_id": r["class_id"],
                                "class_code": r["class_code"] or "",
                            })
                            embs.append(vec)
                    except Exception:
                        continue

                with self.lock:
                    self.students = students
                    self.embeddings = np.vstack(embs) if embs else None
        finally:
            conn.close()

    def recognize(self, face):
        with self.lock:
            embs = self.embeddings
            students = self.students
            thresh = self.settings["cosine_threshold"]
        if embs is None or len(students) == 0:
            return None, "Unknown", 0.0
        sims = embs @ face.normed_embedding
        idx = int(sims.argmax())
        score = float(sims[idx])
        if score >= thresh:
            return students[idx]["student_id"], students[idx]["full_name"], score
        return None, "Unknown", score

    def estimate_pose(self, frame, face):
        if head_pose is not None:
            p, y, r = head_pose(frame, face.landmark_2d_106)
            return float(p), float(y), float(r)
        return tuple(float(v) for v in face.pose)

    def start_camera(self):
        with self.lock:
            if self.camera_active and self.thread and self.thread.is_alive():
                return True
            self.cap = cv2.VideoCapture(0)
            if not self.cap.isOpened():
                self.cap = None
                return False
            self.camera_active = True
            self.thread = threading.Thread(target=self._camera_loop, daemon=True)
            self.thread.start()
            return True

    def stop_camera(self):
        with self.lock:
            self.camera_active = False
        if self.thread and self.thread.is_alive():
            self.thread.join(timeout=3.0)
        with self.lock:
            if self.cap is not None:
                self.cap.release()
                self.cap = None
            self.latest_jpeg = None
            self.latest_raw_frame = None
            self.last_frame_faces = []
            self.fps = 0.0

    def _close_open_violation(self, sid: str, now_ts: float):
        ds = self.distract_state.pop(sid, None)
        if not ds or not ds.get("violation_id"):
            return
        dur = round(max(now_ts - ds["start_ts"], 0.1), 2)
        end_dt = datetime.fromtimestamp(now_ts).strftime("%Y-%m-%d %H:%M:%S")
        try:
            conn = get_db()
            with conn.cursor() as cur:
                cur.execute(
                    """
                    UPDATE violations
                    SET end_time = %s, duration_sec = %s, max_pitch = %s, max_yaw = %s
                    WHERE id = %s
                    """,
                    (end_dt, dur, round(ds["max_pitch"], 1), round(ds["max_yaw"], 1), ds["violation_id"]),
                )
            conn.close()
        except Exception as e:
            print(f"[AI] Lỗi cập nhật violation: {e}")

        for v in self.recent_violations:
            if v["id"] == ds["violation_id"]:
                v["duration_sec"] = dur
                break

    def _flush_attendance(self):
        if self.session_id is None or not self.checked_in:
            return
        try:
            conn = get_db()
            with conn.cursor() as cur:
                for sid, info in list(self.checked_in.items()):
                    cur.execute(
                        """
                        UPDATE attendance
                        SET last_seen_time = %s,
                            total_focus_sec = %s,
                            total_distract_sec = %s,
                            violation_count = %s
                        WHERE session_id = %s AND student_id = %s
                        """,
                        (
                            info["last_seen_time"],
                            round(info["total_focus_sec"], 2),
                            round(info["total_distract_sec"], 2),
                            info["violation_count"],
                            self.session_id,
                            sid,
                        ),
                    )
            conn.close()
        except Exception as e:
            print(f"[AI] Lỗi flush attendance: {e}")

    def _camera_loop(self):
        prev_ts = time.time()
        while True:
            with self.lock:
                if not self.camera_active or self.cap is None:
                    break
                cap = self.cap

            ok, frame = cap.read()
            if not ok or frame is None:
                time.sleep(0.05)
                continue

            now_ts = time.time()
            dt = min(max(now_ts - prev_ts, 0.01), 1.0)
            fps = 1.0 / max(now_ts - prev_ts, 1e-6)
            prev_ts = now_ts

            raw_copy = frame.copy()
            faces = face_app.get(frame)

            with self.lock:
                st = dict(self.settings)
                active_sid = self.session_id

            frame_faces = []
            seen_now = set()

            for face in faces:
                sid, name, score = self.recognize(face)
                p, y, r = self.estimate_pose(frame, face)

                with self.lock:
                    p0, y0 = self.baseline.get(sid, (0.0, 0.0)) if sid else (0.0, 0.0)
                    is_cal = sid in self.baseline if sid else False

                dp = p - p0
                dy = y - y0
                bad_yaw = abs(dy) > st["yaw_threshold"]
                bad_pitch = abs(dp) > st["pitch_threshold"]
                is_distracted = bad_yaw or bad_pitch

                color = (0, 0, 220) if is_distracted else (0, 175, 0)
                x1, y1, x2, y2 = face.bbox.astype(int)
                cv2.rectangle(frame, (x1, y1), (x2, y2), color, 2)

                label1 = f"{sid or ''} {name} ({score:.2f})".strip()
                label2 = f"P{p:+.0f} Y{y:+.0f} R{r:+.0f}  dP{dp:+.0f} dY{dy:+.0f}"
                cv2.putText(frame, label1, (x1, max(y1 - 28, 20)), cv2.FONT_HERSHEY_SIMPLEX, 0.58, color, 2)
                cv2.putText(frame, label2, (x1, max(y1 - 8, 38)), cv2.FONT_HERSHEY_SIMPLEX, 0.54, color, 2)

                frame_faces.append({
                    "student_id": sid,
                    "full_name": name,
                    "cosine": round(float(score), 3),
                    "pitch": round(float(p), 1),
                    "yaw": round(float(y), 1),
                    "roll": round(float(r), 1),
                    "dp": round(float(dp), 1),
                    "dy": round(float(dy), 1),
                    "is_distracted": bool(is_distracted),
                    "calibrated": bool(is_cal),
                })

                # Nếu đang trong phiên giám sát & nhận diện được sinh viên
                if active_sid is not None and sid is not None:
                    seen_now.add(sid)
                    now_str = datetime.fromtimestamp(now_ts).strftime("%Y-%m-%d %H:%M:%S")

                    # 1. Điểm danh tự động (xác nhận sau attendance_confirm_seconds)
                    if sid not in self.checked_in:
                        first_seen = self.seen_streak.setdefault(sid, now_ts)
                        if (now_ts - first_seen) >= st["attendance_confirm_seconds"]:
                            self.checked_in[sid] = {
                                "student_id": sid,
                                "full_name": name,
                                "check_in_time": now_str,
                                "last_seen_time": now_str,
                                "total_focus_sec": 0.0,
                                "total_distract_sec": 0.0,
                                "violation_count": 0,
                            }
                            try:
                                conn = get_db()
                                with conn.cursor() as cur:
                                    cur.execute(
                                        """
                                        INSERT IGNORE INTO attendance (session_id, student_id, check_in_time, last_seen_time)
                                        VALUES (%s, %s, %s, %s)
                                        """,
                                        (active_sid, sid, now_str, now_str),
                                    )
                                conn.close()
                            except Exception as e:
                                print(f"[AI] Lỗi điểm danh: {e}")

                    # 2. Cộng thời gian tập trung / mất tập trung + xử lý vi phạm
                    if sid in self.checked_in:
                        att = self.checked_in[sid]
                        att["last_seen_time"] = now_str
                        if is_distracted:
                            att["total_distract_sec"] += dt
                            vtype = "both" if (bad_yaw and bad_pitch) else ("yaw" if bad_yaw else "pitch")
                            ds = self.distract_state.get(sid)
                            if ds is None:
                                ds = {
                                    "start_ts": now_ts,
                                    "start_str": now_str,
                                    "max_pitch": abs(dp),
                                    "max_yaw": abs(dy),
                                    "vtype": vtype,
                                    "violation_id": None,
                                }
                                self.distract_state[sid] = ds
                            else:
                                ds["max_pitch"] = max(ds["max_pitch"], abs(dp))
                                ds["max_yaw"] = max(ds["max_yaw"], abs(dy))
                                if ds["vtype"] != vtype:
                                    ds["vtype"] = "both"

                            elapsed = now_ts - ds["start_ts"]
                            if ds["violation_id"] is None and elapsed >= st["distract_seconds"]:
                                # Chụp ảnh bằng chứng
                                fname = f"vio_s{active_sid}_{sid}_{int(now_ts)}.jpg"
                                fpath = os.path.join(EVIDENCE_DIR, fname)
                                ev_img = frame.copy()
                                cv2.putText(
                                    ev_img,
                                    f"VI PHAM: {now_str} | {vtype.upper()}",
                                    (12, ev_img.shape[0] - 14),
                                    cv2.FONT_HERSHEY_SIMPLEX,
                                    0.6,
                                    (0, 0, 255),
                                    2,
                                )
                                ok_ev, buf_ev = cv2.imencode(".jpg", ev_img, [cv2.IMWRITE_JPEG_QUALITY, 90])
                                if ok_ev:
                                    with open(fpath, "wb") as f_ev:
                                        f_ev.write(buf_ev.tobytes())
                                rel_img = f"uploads/evidence/{fname}"

                                try:
                                    conn = get_db()
                                    with conn.cursor() as cur:
                                        cur.execute(
                                            """
                                            INSERT INTO violations
                                            (session_id, student_id, violation_type, start_time, duration_sec, max_pitch, max_yaw, evidence_image)
                                            VALUES (%s, %s, %s, %s, %s, %s, %s, %s)
                                            """,
                                            (
                                                active_sid,
                                                sid,
                                                ds["vtype"],
                                                ds["start_str"],
                                                round(elapsed, 2),
                                                round(ds["max_pitch"], 1),
                                                round(ds["max_yaw"], 1),
                                                rel_img,
                                            ),
                                        )
                                        vio_id = cur.lastrowid
                                    conn.close()
                                    ds["violation_id"] = vio_id
                                    att["violation_count"] += 1
                                    self.recent_violations.insert(0, {
                                        "id": vio_id,
                                        "student_id": sid,
                                        "full_name": name,
                                        "violation_type": ds["vtype"],
                                        "start_time": ds["start_str"],
                                        "duration_sec": round(elapsed, 2),
                                        "evidence_image": rel_img,
                                    })
                                    self.recent_violations = self.recent_violations[:15]
                                except Exception as e:
                                    print(f"[AI] Lỗi lưu violation: {e}")
                        else:
                            att["total_focus_sec"] += dt
                            if sid in self.distract_state:
                                self._close_open_violation(sid, now_ts)

            # Đóng các vi phạm nếu sinh viên rời khung hình quá 2 giây
            if active_sid is not None:
                for sid in list(self.seen_streak.keys()):
                    if sid not in seen_now and sid not in self.checked_in:
                        self.seen_streak.pop(sid, None)
                for sid in list(self.distract_state.keys()):
                    if sid not in seen_now:
                        self._close_open_violation(sid, now_ts)

                if now_ts - self.last_flush_ts >= 2.0:
                    self._flush_attendance()
                    self.last_flush_ts = now_ts

            # Overlay thanh thông tin nhỏ trên cùng khung hình
            status_txt = f"{fps:.1f} FPS | {'GPU' if CO_GPU else 'CPU'}"
            if active_sid is not None:
                status_txt += f" | DANG GIAM SAT (Phien #{active_sid})"
            else:
                status_txt += " | CHE DO XEM TRUOC"
            cv2.rectangle(frame, (0, 0), (frame.shape[1], 32), (15, 23, 42), -1)
            cv2.putText(frame, status_txt, (10, 22), cv2.FONT_HERSHEY_SIMPLEX, 0.55, (248, 250, 252), 1)

            ok_jpg, buf = cv2.imencode(".jpg", frame, [cv2.IMWRITE_JPEG_QUALITY, 82])
            with self.lock:
                self.latest_raw_frame = raw_copy
                if ok_jpg:
                    self.latest_jpeg = buf.tobytes()
                self.fps = round(fps, 1)
                self.last_frame_faces = frame_faces


state = MonitorState()
state.seed_from_database_json()
state.reload_from_db()

# ---------- FastAPI App ----------
app = FastAPI(title="Face Monitor AI API")
app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)


class SessionStartReq(BaseModel):
    class_id: Optional[int] = None
    subject_name: str = "Buổi học"


class RegisterFaceReq(BaseModel):
    student_id: str
    full_name: str
    class_id: Optional[int] = None


@app.get("/api/health")
def api_health():
    with state.lock:
        return {
            "ok": True,
            "device": "GPU" if CO_GPU else "CPU",
            "headpose_model": "headpose.onnx" if head_pose else "insightface",
            "camera_active": state.camera_active,
            "session_id": state.session_id,
            "student_count": len(state.students),
            "settings": state.settings,
        }


@app.post("/api/camera/start")
def api_camera_start():
    if not state.start_camera():
        raise HTTPException(status_code=500, detail="Không thể mở webcam")
    return {"ok": True, "camera_active": True}


@app.post("/api/camera/stop")
def api_camera_stop():
    if state.session_id is not None:
        api_session_stop()
    state.stop_camera()
    return {"ok": True, "camera_active": False}


@app.get("/video_feed")
def video_feed():
    if not state.camera_active:
        state.start_camera()

    def gen():
        while True:
            with state.lock:
                active = state.camera_active
                jpg = state.latest_jpeg
            if not active:
                break
            if jpg is not None:
                yield (
                    b"--frame\r\n"
                    b"Content-Type: image/jpeg\r\n\r\n" + jpg + b"\r\n"
                )
            time.sleep(0.04)

    return StreamingResponse(gen(), media_type="multipart/x-mixed-replace; boundary=frame")


@app.post("/api/session/start")
def api_session_start(req: SessionStartReq):
    if not state.start_camera():
        raise HTTPException(status_code=500, detail="Không thể mở webcam")

    state.reload_from_db()
    now_str = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    conn = get_db()
    try:
        with conn.cursor() as cur:
            cur.execute("UPDATE sessions SET status='ended', end_time=NOW() WHERE status='running'")
            cur.execute(
                "INSERT INTO sessions (class_id, subject_name, start_time, status) VALUES (%s, %s, %s, 'running')",
                (req.class_id, req.subject_name.strip() or "Buổi học", now_str),
            )
            sid = cur.lastrowid
    finally:
        conn.close()

    with state.lock:
        state.session_id = sid
        state.session_class_id = req.class_id
        state.session_subject = req.subject_name.strip() or "Buổi học"
        state.session_start = now_str
        state.seen_streak.clear()
        state.checked_in.clear()
        state.distract_state.clear()
        state.recent_violations.clear()
        state.last_flush_ts = time.time()

    return {"ok": True, "session_id": sid, "start_time": now_str}


@app.post("/api/session/stop")
def api_session_stop():
    with state.lock:
        sid = state.session_id
    if sid is None:
        return {"ok": True, "message": "Không có phiên nào đang chạy"}

    now_ts = time.time()
    for stu_id in list(state.distract_state.keys()):
        state._close_open_violation(stu_id, now_ts)
    state._flush_attendance()

    conn = get_db()
    try:
        with conn.cursor() as cur:
            cur.execute("UPDATE sessions SET status='ended', end_time=NOW() WHERE id=%s", (sid,))
    finally:
        conn.close()

    with state.lock:
        state.session_id = None
        state.session_class_id = None
        state.session_subject = ""
        state.session_start = None
        state.seen_streak.clear()
        state.checked_in.clear()
        state.distract_state.clear()
        state.recent_violations.clear()

    return {"ok": True, "ended_session_id": sid}


@app.post("/api/calibrate")
def api_calibrate():
    with state.lock:
        faces = list(state.last_frame_faces)
    calibrated = {}
    for f in faces:
        sid = f["student_id"]
        if sid:
            with state.lock:
                state.baseline[sid] = (f["pitch"], f["yaw"])
            calibrated[sid] = {"full_name": f["full_name"], "pitch0": f["pitch"], "yaw0": f["yaw"]}
    if not calibrated:
        return {"ok": False, "message": "Chưa nhận diện được sinh viên nào trong khung hình để lấy mốc."}
    return {"ok": True, "calibrated": calibrated}


@app.post("/api/register_face")
def api_register_face(req: RegisterFaceReq):
    sid = req.student_id.strip()
    name = req.full_name.strip()
    if not sid or not name:
        raise HTTPException(status_code=400, detail="Mã sinh viên và họ tên không được để trống")

    if not state.camera_active:
        if not state.start_camera():
            raise HTTPException(status_code=500, detail="Không thể mở webcam")
        time.sleep(0.5)

    with state.lock:
        frame = None if state.latest_raw_frame is None else state.latest_raw_frame.copy()

    if frame is None:
        raise HTTPException(status_code=400, detail="Chưa có khung hình từ webcam, vui lòng thử lại")

    faces = face_app.get(frame)
    if len(faces) != 1:
        raise HTTPException(
            status_code=400,
            detail=f"Phát hiện {len(faces)} khuôn mặt. Cần đảm bảo có đúng 1 khuôn mặt rõ nét trong khung hình.",
        )

    emb = faces[0].normed_embedding.tolist()
    conn = get_db()
    try:
        with conn.cursor() as cur:
            cur.execute(
                """
                INSERT INTO students (student_id, full_name, class_id, embedding)
                VALUES (%s, %s, %s, %s)
                ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), class_id = VALUES(class_id), embedding = VALUES(embedding)
                """,
                (sid, name, req.class_id, json.dumps(emb)),
            )
    finally:
        conn.close()

    # Đồng bộ ngược về database.json để tương thích main.py / xem_tu_the.py
    try:
        legacy = []
        if os.path.exists(DATABASE_JSON):
            with open(DATABASE_JSON, "r", encoding="utf-8") as f:
                legacy = json.load(f)
        legacy = [x for x in legacy if str(x.get("student_id")) != sid]
        legacy.append({"student_id": sid, "name": name, "embedding": emb})
        with open(DATABASE_JSON, "w", encoding="utf-8") as f:
            json.dump(legacy, f, ensure_ascii=False, indent=4)
    except Exception as e:
        print(f"[AI] Cảnh báo đồng bộ database.json: {e}")

    state.reload_from_db()
    return {"ok": True, "student_id": sid, "full_name": name}


@app.post("/api/reload")
def api_reload():
    state.reload_from_db()
    return {"ok": True, "student_count": len(state.students), "settings": state.settings}


@app.get("/api/live_state")
def api_live_state():
    with state.lock:
        att_list = []
        for info in state.checked_in.values():
            total = info["total_focus_sec"] + info["total_distract_sec"]
            pct = round((info["total_focus_sec"] / total) * 100, 1) if total > 0 else 100.0
            att_list.append({
                **info,
                "total_focus_sec": round(info["total_focus_sec"], 1),
                "total_distract_sec": round(info["total_distract_sec"], 1),
                "focus_percent": pct,
            })
        return {
            "ok": True,
            "device": "GPU" if CO_GPU else "CPU",
            "camera_active": state.camera_active,
            "fps": state.fps,
            "session": {
                "id": state.session_id,
                "class_id": state.session_class_id,
                "subject_name": state.session_subject,
                "start_time": state.session_start,
            } if state.session_id is not None else None,
            "settings": state.settings,
            "faces": list(state.last_frame_faces),
            "attendance": att_list,
            "recent_violations": list(state.recent_violations),
        }


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host="127.0.0.1", port=8000)
