"""xem_tu_the.py - Nhận diện sinh viên + hiện góc đầu (pitch, yaw, roll) trên webcam.

Đặt file này CÙNG THƯ MỤC với main.py và database.json của nhóm.
- Có models/headpose.onnx + models/head_pose_onnx.py (tải từ Kaggle về)  -> dùng mô hình NHÓM TỰ TRAIN
- Chưa có                                                                -> dùng tạm face.pose của InsightFace

Phím:  C = lấy mốc "nhìn thẳng" (nhìn vào màn hình rồi bấm)
       R = bật/tắt ghi góc ra file goc_dau.csv (để họp nhóm chọn ngưỡng)
       Q = thoát
"""
import os, sys, csv, time, json
import cv2
import numpy as np
import onnxruntime as ort
from insightface.app import FaceAnalysis

THU_MUC = os.path.dirname(os.path.abspath(__file__))
DATABASE_FILE = os.path.join(THU_MUC, "database.json")
ONNX = os.path.join(THU_MUC, "models", "headpose.onnx")
NGUONG_COS = 0.45            # giữ như main.py; sau này chọn lại bằng ROC
NGUONG_YAW, NGUONG_PITCH = 30, 20   # ngưỡng TẠM để hiển thị, nhóm chốt sau khi xem số liệu

# ---------- 1. Mô hình InsightFace: dùng GPU nếu có, không thì CPU ----------
co_gpu = "CUDAExecutionProvider" in ort.get_available_providers()
if co_gpu and hasattr(ort, "preload_dlls"):
    ort.preload_dlls()
co_onnx = os.path.exists(ONNX)
modules = ["detection", "recognition", "landmark_2d_106"] + ([] if co_onnx else ["landmark_3d_68"])
app = FaceAnalysis(name="buffalo_l",
                   allowed_modules=modules,
                   providers=(["CUDAExecutionProvider"] if co_gpu else []) + ["CPUExecutionProvider"])
app.prepare(ctx_id=0 if co_gpu else -1, det_size=(640, 640))
print("InsightFace chạy bằng", "GPU" if co_gpu else "CPU")

# ---------- 2. Mô hình tư thế đầu ----------
hp = None
if co_onnx:
    sys.path.insert(0, os.path.join(THU_MUC, "models"))
    from head_pose_onnx import HeadPose
    hp = HeadPose(ONNX, gpu=co_gpu)
    print("Tư thế đầu: mô hình nhóm tự train (models/headpose.onnx)")
else:
    print("Chưa có models/headpose.onnx -> dùng tạm face.pose của InsightFace")


def uoc_luong_goc(frame, face):
    """Trả về (pitch, yaw, roll) độ."""
    if hp is not None:
        return hp(frame, face.landmark_2d_106)
    return tuple(float(v) for v in face.pose)          # InsightFace: [pitch, yaw, roll]


# ---------- 3. Dữ liệu sinh viên (định dạng database.json của nhóm) ----------
with open(DATABASE_FILE, "r", encoding="utf-8") as f:
    db = json.load(f)
if not db:
    raise SystemExit("database.json chưa có sinh viên nào - chạy main.py đăng ký trước")
E = np.array([s["embedding"] for s in db], np.float32)
E /= np.linalg.norm(E, axis=1, keepdims=True)


def nhan_dien(face):
    sims = E @ face.normed_embedding                    # cosine với TẤT CẢ sinh viên cùng lúc
    k = int(sims.argmax())
    if sims[k] >= NGUONG_COS:
        return db[k]["student_id"], db[k]["name"], float(sims[k])
    return None, "Unknown", float(sims[k])


# ---------- 4. Vòng lặp webcam ----------
cap = cv2.VideoCapture(0)
if not cap.isOpened():
    raise SystemExit("Không mở được webcam")
moc = {}                     # mssv -> (pitch0, yaw0) khi bấm C
ghi, f_csv, w_csv = False, None, None
t_truoc = time.time()

while True:
    ok, frame = cap.read()
    if not ok:
        break
    faces = app.get(frame)
    for face in faces:
        mssv, ten, s = nhan_dien(face)
        p, y, r = uoc_luong_goc(frame, face)
        p0, y0 = moc.get(mssv, (0.0, 0.0))
        dp, dy = p - p0, y - y0
        xao = abs(dy) > NGUONG_YAW or abs(dp) > NGUONG_PITCH
        mau = (0, 0, 255) if xao else (0, 200, 0)
        x1, y1, x2, y2 = face.bbox.astype(int)
        cv2.rectangle(frame, (x1, y1), (x2, y2), mau, 2)
        cv2.putText(frame, f"{mssv or ''} {ten} ({s:.2f})", (x1, y1 - 30), cv2.FONT_HERSHEY_SIMPLEX, 0.6, mau, 2)
        cv2.putText(frame, f"P{p:+.0f} Y{y:+.0f} R{r:+.0f}  dP{dp:+.0f} dY{dy:+.0f}", (x1, y1 - 8),
                    cv2.FONT_HERSHEY_SIMPLEX, 0.6, mau, 2)
        if ghi and w_csv:
            w_csv.writerow([f"{time.time():.3f}", mssv or "Unknown", f"{p:.1f}", f"{y:.1f}", f"{r:.1f}", f"{s:.3f}"])
    t = time.time(); fps = 1 / max(t - t_truoc, 1e-6); t_truoc = t
    cv2.putText(frame, f"{fps:.1f} FPS  {'GHI' if ghi else ''}  [C] moc  [R] ghi  [Q] thoat", (10, 25),
                cv2.FONT_HERSHEY_SIMPLEX, 0.6, (255, 255, 0), 2)
    cv2.imshow("Nhan dien + tu the dau", frame)

    k = cv2.waitKey(1) & 0xFF
    if k == ord("q"):
        break
    if k == ord("c"):                                   # lấy mốc nhìn thẳng cho từng người đang trong khung
        for face in faces:
            mssv = nhan_dien(face)[0]
            p, y, _ = uoc_luong_goc(frame, face)
            moc[mssv] = (p, y)
        print("Đã lấy mốc nhìn thẳng:", moc)
    if k == ord("r"):
        ghi = not ghi
        if ghi:
            moi = not os.path.exists("goc_dau.csv")
            f_csv = open("goc_dau.csv", "a", newline="", encoding="utf-8"); w_csv = csv.writer(f_csv)
            if moi:
                w_csv.writerow(["thoi_gian", "mssv", "pitch", "yaw", "roll", "cosine"])
            print("Bắt đầu ghi goc_dau.csv")
        elif f_csv:
            f_csv.close(); f_csv = w_csv = None; print("Đã dừng ghi")

if f_csv:
    f_csv.close()
cap.release()
cv2.destroyAllWindows()
