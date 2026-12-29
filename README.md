
# HỆ THỐNG NHẬN DIỆN SINH VIÊN

## 1. Giới thiệu

Dự án xây dựng chức năng nhận diện sinh viên thông qua webcam bằng công nghệ trí tuệ nhân tạo (AI).

Hệ thống sử dụng InsightFace kết hợp mô hình ArcFace để phát hiện khuôn mặt và trích xuất vector đặc trưng. Sau đó, hệ thống so sánh vector khuôn mặt thu được với dữ liệu đã đăng ký để xác định danh tính sinh viên.

## 2. Công nghệ sử dụng

- Python: Ngôn ngữ lập trình chính.
- InsightFace: Phát hiện khuôn mặt và trích xuất đặc trưng.
- ArcFace: Mô hình nhận diện và mã hóa đặc trưng khuôn mặt.
- ONNX Runtime: Môi trường thực thi mô hình AI.
- OpenCV: Thu thập và xử lý hình ảnh từ webcam.
- NumPy: Xử lý vector và tính độ tương đồng Cosine Similarity.
- JSON: Lưu trữ thông tin sinh viên và vector khuôn mặt.

## 3. Cấu trúc dự án

FaceRecognition/
│
├── main.py
├── database.json
├── requirements.txt
└── README.md

## 4. Yêu cầu môi trường

- Python 3.10 hoặc phiên bản tương thích với các thư viện.
- Webcam.
- Kết nối Internet trong lần đầu chạy để tải mô hình InsightFace.

## 5. Hướng dẫn cài đặt

### Bước 1: Tải mã nguồn

Clone dự án từ GitHub hoặc tải mã nguồn về máy.

### Bước 2: Tạo môi trường ảo (khuyến nghị)

python -m venv venv

Kích hoạt môi trường ảo trên Windows:

venv\Scripts\activate

### Bước 3: Cài đặt thư viện

pip install -r requirements.txt

### Bước 4: Chuẩn bị dữ liệu

Tạo file database.json với nội dung ban đầu:

[]

File này dùng để lưu mã sinh viên, họ tên và vector đặc trưng khuôn mặt.

### Bước 5: Chạy chương trình

python main.py

## 6. Hướng dẫn sử dụng

Sau khi chạy chương trình, menu chức năng xuất hiện:

1. Đăng ký khuôn mặt sinh viên
2. Nhận diện sinh viên
3. Thoát

### Chức năng 1: Đăng ký khuôn mặt

- Nhập mã sinh viên.
- Nhập họ tên.
- Webcam được bật.
- Đưa khuôn mặt vào camera.
- Nhấn phím SPACE để đăng ký.
- Hệ thống trích xuất vector đặc trưng và lưu vào database.json.

### Chức năng 2: Nhận diện sinh viên

- Webcam được bật.
- Hệ thống phát hiện khuôn mặt.
- InsightFace và ArcFace trích xuất vector đặc trưng.
- So sánh vector mới với dữ liệu đã đăng ký bằng Cosine Similarity.
- Hiển thị mã sinh viên và họ tên nếu nhận diện thành công.
- Hiển thị Unknown nếu không tìm thấy danh tính phù hợp.

Nhấn Q để thoát cửa sổ webcam.

## 7. Lưu ý

- File database.json chứa dữ liệu sinh trắc học dạng vector, cần được bảo vệ.
- Không xóa database.json nếu muốn giữ lại dữ liệu sinh viên đã đăng ký.
- Lần đầu chạy chương trình, InsightFace có thể tự động tải mô hình buffalo_l.
- Ngưỡng Cosine Similarity cần được hiệu chỉnh dựa trên dữ liệu kiểm thử thực tế.
- Mô hình InsightFace được sử dụng là mô hình pretrained, nhóm không huấn luyện lại ArcFace trong chương trình này.

## 8. Tác giả

Dự án phục vụ mục đích học tập và nghiên cứu.
