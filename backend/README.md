# Backend PHP EduCenter ERP

PHP 8.4, CodeIgniter 4, MySQLi, JWT/bcrypt; source nằm tại app/Modules/Module/Features/Feature theo MVC. HTTP vào public/index.php, CLI dùng spark; chỉ public thư mục public/.

- [Cài/chạy PHP, tạo Admin và kiểm tra server](../docs/huong-dan-cai-dat-va-su-dung.md#chay-web).
- [Kiến trúc và phân tầng](../docs/thong-tin-do-an.md#kien-truc).
- [Danh sách API hiện có](../docs/thong-tin-do-an.md#api), [chi tiết Catalog/Permissions](../docs/thong-tin-do-an.md#api-quan-tri).
- [Quyền và nghiệp vụ chuẩn](../docs/thong-tin-do-an.md#quy-tac), [tiến độ/việc còn lại](../docs/thong-tin-do-an.md#tien-do).
- [Kiểm thử và triển khai](../docs/huong-dan-cai-dat-va-su-dung.md#kiem-thu).

API kiểm tra quyền và phạm vi dữ liệu theo tài khoản. Chỉ Admin xếp lớp và xem tiền lương. Google Sign-In, SePay, payOS và worker email cần cấu hình theo môi trường. Chạy `pwsh -File backend/scripts/test.ps1` từ thư mục gốc để kiểm tra trên MySQL cô lập.
