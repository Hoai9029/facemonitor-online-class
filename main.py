
import cv2
import json
import numpy as np
from insightface.app import FaceAnalysis

#Khởi tạo mô hình

app = FaceAnalysis(
    name="buffalo_l",
    providers=["CPUExecutionProvider"]
)

app.prepare(ctx_id=-1, det_size=(640, 640))

DATABASE_FILE = "database.json"

print("Da khoi tao mo hinh thanh cong!")



# 2. DOC VA LUU DU LIEU SINH VIEN


def load_database():
    try:
        with open(DATABASE_FILE, "r", encoding="utf-8") as f:
            return json.load(f)
    except (FileNotFoundError, json.JSONDecodeError):
        return []


def save_database(database):
    with open(DATABASE_FILE, "w", encoding="utf-8") as f:
        json.dump(database, f, ensure_ascii=False, indent=4)



# 3. DANG KY KHUON MAT SINH VIEN

def register_student():

    student_id = input("Nhap ma sinh vien: ").strip()
    name = input("Nhap ho ten: ").strip()

    if not student_id or not name:
        print("Thong tin khong duoc de trong!")
        return

    database = load_database()

    # Kiem tra ma sinh vien da ton tai
    for student in database:
        if student["student_id"] == student_id:
            print("Ma sinh vien da duoc dang ky!")
            return

    cap = cv2.VideoCapture(0)

    if not cap.isOpened():
        print("Khong the mo webcam!")
        return

    print("Nhan SPACE de chup khuon mat")
    print("Nhan Q de thoat")

    while True:

        ret, frame = cap.read()

        if not ret:
            break

        cv2.imshow("Dang ky khuon mat", frame)

        key = cv2.waitKey(1) & 0xFF

        if key == ord(' '):

            faces = app.get(frame)

            if len(faces) == 1:

                # Trich xuat vector dac trung ArcFace
                embedding = faces[0].normed_embedding

                student = {
                    "student_id": student_id,
                    "name": name,
                    "embedding": embedding.tolist()
                }

                database.append(student)

                save_database(database)

                print("Dang ky sinh vien thanh cong!")
                break

            else:
                print("Can dam bao chi co 1 khuon mat!")

        elif key == ord('q'):
            break

    cap.release()
    cv2.destroyAllWindows()



# 4. TINH DO TUONG DONG 

def cosine_similarity(vector1, vector2):

    vector1 = np.array(vector1)
    vector2 = np.array(vector2)

    similarity = np.dot(vector1, vector2) / (
        np.linalg.norm(vector1) * np.linalg.norm(vector2)
    )

    return similarity


# 5. NHAN DIEN SINH VIEN


def recognize_student():

    database = load_database()

    if len(database) == 0:
        print("Chua co du lieu sinh vien!")
        return

    cap = cv2.VideoCapture(0)

    if not cap.isOpened():
        print("Khong the mo webcam!")
        return

    print("Dang nhan dien sinh vien...")
    print("Nhan Q de thoat")

    while True:

        ret, frame = cap.read()

        if not ret:
            break

        faces = app.get(frame)

        for face in faces:

            # Trich xuat vector khuon mat hien tai
            embedding = face.normed_embedding

            best_similarity = -1
            best_student = None

            # So sanh voi tat ca sinh vien da dang ky
            for student in database:

                similarity = cosine_similarity(
                    embedding,
                    student["embedding"]
                )

                if similarity > best_similarity:
                    best_similarity = similarity
                    best_student = student

            # Nguong thu nghiem, can hieu chinh
            threshold = 0.45

            if best_similarity >= threshold:

                label = (
                    best_student["student_id"]
                    + " - "
                    + best_student["name"]
                )

            else:
                label = "Unknown"

            # Ve khung nhan dien
            x1, y1, x2, y2 = face.bbox.astype(int)

            cv2.rectangle(
                frame,
                (x1, y1),
                (x2, y2),
                (0, 255, 0),
                2
            )

            cv2.putText(
                frame,
                label,
                (x1, y1 - 10),
                cv2.FONT_HERSHEY_SIMPLEX,
                0.7,
                (0, 255, 0),
                2
            )

        cv2.imshow("Nhan dien sinh vien", frame)

        if cv2.waitKey(1) & 0xFF == ord('q'):
            break

    cap.release()
    cv2.destroyAllWindows()


# ==========================================
# 6. MENU CHUONG TRINH
# ==========================================

while True:

    print("\n========== HE THONG NHAN DIEN SINH VIEN ==========")
    print("1. Dang ky khuon mat sinh vien")
    print("2. Nhan dien sinh vien")
    print("3. Thoat")

    choice = input("Nhap lua chon: ")

    if choice == "1":

        register_student()

    elif choice == "2":

        recognize_student()

    elif choice == "3":

        print("Ket thuc chuong trinh!")
        break

    else:

        print("Lua chon khong hop le!")
