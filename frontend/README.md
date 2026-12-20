# Frontend EduCenter ERP

Khung HTML/CSS/JavaScript đặt tại src/modules/module/features/feature; component/style/service dùng chung nằm tại src/shared/. Manifest module/feature: [shared/modules.json](../shared/modules.json).

- [Cấu trúc và cách tích hợp với PHP/Ajax](../docs/thong-tin-do-an.md#kien-truc).
- [Figma và các màn cần bổ sung/chỉnh sửa](../docs/thong-tin-do-an.md#figma).
- [Nghiệp vụ/quyền và API](../docs/thong-tin-do-an.md#quy-tac).
- [Cài/chạy dự án và dùng bản web hiện có](../docs/huong-dan-cai-dat-va-su-dung.md).
- [Giao diện gốc tham khảo](../docs/demo/index.html).

Đăng nhập tại `/login`. Cổng `/app` phục vụ Admin, Giáo vụ, Giáo viên, Gia sư, Trợ giảng và Phụ huynh. Khi sửa `src/shared/utils/teaching-portal.js`, kiểm tra cả ba vai trò đứng lớp. Kiểm tra lịch hiện tại và lịch đề xuất ở cổng Giáo vụ. Giữ nguyên bản tham chiếu `docs/demo/index.html`.
