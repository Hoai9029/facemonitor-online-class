# head_pose_onnx.py - ước lượng tư thế đầu bằng mô hình nhóm tự huấn luyện trên 300W-LP
# Dùng: hp = HeadPose("headpose.onnx"); pitch, yaw, roll = hp(anh_bgr, diem_moc)   (độ)
#   diem_moc: mảng (N,2) điểm mốc khuôn mặt, ví dụ face.landmark_2d_106 của InsightFace
import numpy as np, onnxruntime as ort
from PIL import Image

MEAN = np.array([0.485, 0.456, 0.406], np.float32); STD = np.array([0.229, 0.224, 0.225], np.float32)

def hop_vuong(pts, k=0.3):
    # cắt mặt GIỐNG HỆT lúc huấn luyện: hộp bao điểm mốc, nới rộng (trán 2k, hai bên/dưới 0.6k), lấy hình vuông
    x0, y0 = pts.min(0); x1, y1 = pts.max(0); bw, bh = x1 - x0, y1 - y0
    x0 -= 0.6 * k * bw; x1 += 0.6 * k * bw; y0 -= 2 * k * bh; y1 += 0.6 * k * bh
    cx, cy, s = (x0 + x1) / 2, (y0 + y1) / 2, max(x1 - x0, y1 - y0)
    return int(cx - s / 2), int(cy - s / 2), int(cx + s / 2), int(cy + s / 2)

def cat_resize(img_bgr, box):
    # cắt + đổi kích thước bằng PIL, GIỐNG HỆT lúc huấn luyện (PIL.crop: vùng ngoài ảnh = đen; resize BILINEAR)
    rgb = Image.fromarray(np.ascontiguousarray(img_bgr[:, :, ::-1]))
    return np.asarray(rgb.crop(box).resize((224, 224), Image.BILINEAR), np.float32) / 255

def R_to_euler(R):
    sy = np.sqrt(R[0, 0] ** 2 + R[1, 0] ** 2)
    return (np.degrees(np.arctan2(R[2, 1], R[2, 2])), np.degrees(np.arctan2(-R[2, 0], sy)),
            np.degrees(np.arctan2(R[1, 0], R[0, 0])))

class HeadPose:
    def __init__(self, path="headpose.onnx", gpu=True):
        prov = (["CUDAExecutionProvider"] if gpu else []) + ["CPUExecutionProvider"]
        self.sess = ort.InferenceSession(path, providers=[p for p in prov if p in ort.get_available_providers()])
    def __call__(self, img_bgr, pts):
        x = cat_resize(img_bgr, hop_vuong(np.asarray(pts, np.float32)))
        x = ((x - MEAN) / STD).transpose(2, 0, 1)[None].astype(np.float32)
        R = self.sess.run(None, {"image": x})[0][0]
        return R_to_euler(R)          # (pitch, yaw, roll) độ
