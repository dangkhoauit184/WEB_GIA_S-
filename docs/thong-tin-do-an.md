# Thông tin và đặc tả tổng hợp đồ án EduCenter ERP

Đặc tả EduCenter ERP · IS207 · Nhóm ALLINONE · Cập nhật ngày 20/12/2026 theo nhánh `develop`, mã ứng dụng `47b956a`, schema `008_security_perf`. Xem [hướng dẫn cài đặt và sử dụng](huong-dan-cai-dat-va-su-dung.md). Các ghi nhận có ngày trước mốc này mô tả lịch sử phát triển.

Tài liệu mô tả cả thiết kế mục tiêu và phần đã triển khai; các nhãn **đã có**, **còn phải làm**, **lịch sử** dùng để tránh nhầm DB/prototype với một website hoàn chỉnh. Không áp dụng lại quy tắc cũ từ Word, demo hoặc Figma khi khác quyết định hiện hành.

## Mục lục

1. [Đề tài, công nghệ và tiêu chí IS207](#tong-quan)
2. [Tác nhân và quyền](#vai-tro)
3. [Các quy tắc đã chốt](#quy-tac)
4. [Quy trình chi tiết và ngoại lệ](#luong-nghiep-vu)
5. [Cấu trúc module và MVC](#kien-truc)
6. [Mô hình dữ liệu và quan hệ](#database)
7. [Luồng cài/nâng cấp và luồng xử lý SQL](#sql-lifecycle)
8. [API đang có và trách nhiệm BE](#api)
9. [Figma và giao diện còn thiếu](#figma)
10. [Tiến độ, kiểm chứng và thứ tự làm tiếp](#tien-do)
    - [Phân công 3 người và quy tắc phối hợp API](#quy-tac-phoi-hop)
11. [Lịch sử và tài liệu nguồn](#lich-su)
12. [Chi tiết API quản trị](#api-quan-tri)
13. [Từ điển dữ liệu toàn bộ 45 bảng](#tu-dien-du-lieu)
14. [Danh mục 20 routine và 57 trigger](#routine-trigger)

<a id="tong-quan"></a>
## 1. Đề tài và công nghệ

EduCenter ERP quản lý trung tâm gia sư/đào tạo từ tiếp nhận nhu cầu, đăng ký khóa, ghép người dạy, xếp lớp/lịch, vận hành buổi học đến học phí, công/lương, thông báo và báo cáo. Có lớp kèm1:1, kèm1:2, lớp nhóm; hình thức online/offline theo dữ liệu lớp.

| Thành phần | Lựa chọn hiện hành |
| --- | --- |
| Backend | PHP 8.4, CodeIgniter 4.7, MVC, Composer lock, MySQLi |
| Frontend | HTML/CSS/JavaScript, Ajax; chia module→feature; không có Node backend song song |
| DB | MySQL 8.4, InnoDB, utf8mb4_unicode_ci, giờ+07:00, READ COMMITTED |
| Phiên | JWT HS256, bcrypt, kiểm tra lại tài khoản/quyền từ DB ở mỗi request |
| Local | Docker Desktop/Compose, Apache document root backend/public |
| Mail thử | Mailpit, cấu hình Email CodeIgniter qua MAIL_* |
| Release | Docker image application, Caddy HTTPS, writable volume, cấu hình riêng |

Đề cương IS207 do chủ đồ án cung cấp: trang 3 và 6–8 đề cập PHP/MySQL, MVC, CodeIgniter, Ajax; trang 17–19 yêu cầu framework PHP/MVC ở bài tập3. Đồ án A1 trang 21 cần khảo sát/phân quyền/thiết kế/nhập dữ liệu, giao diện, tìm kiếm, thêm/xóa/sửa, in/thống kê/hiển thị/gửi mail, triển khai server và báo cáo. Đề tài giữ EduCenter; ví dụ bán hàng/giỏ hàng/SB-Admin của bài tập khác không tự trở thành yêu cầu đồ án này.

Backend đã chuyển Node/Express→PHP, giữ dữ liệu và URL/tên trường phù hợp để tránh viết hai hệ thống song song. Việc chuyển PHP không yêu cầu xóa DB hoặc hash lại mật khẩu cũ.

<a id="vai-tro"></a>
## 2. Tác nhân và quyền

Có **5 nhóm DB**, suy ra **6 vai trò giao diện**. Giáo viên và Gia sư cùng nhóm GiangVien, phân biệt theo nhan_su_chuyen_mon; không tạo nhóm Gia sư thứ sáu chỉ vì có một cổng UI riêng.

| Nhóm DB | Vai trò | Nhiệm vụ và phạm vi |
| --- | --- | --- |
| Admin | ADMIN | Tài khoản/quyền/danh mục/cấu hình; xếp lớp; duyệt nghỉ cả lớp; đối soát nhận tiền online; duyệt điều chỉnh/chốt/trả/mở công; quản lý đơn giá/lương; báo cáo |
| NhanVien | GIAO_VU | Giáo vụ/điều phối/kế toán: tiếp nhận, ghép người dạy, hồ sơ theo quyền, xếp lịch/bù, duyệt nghỉ cá nhân, chốt học phí/phát hành hóa đơn, theo dõi tiền đã nhận |
| GiangVien | GIAO_VIEN/GIA_SU | Hồ sơ/lịch rảnh của mình, đề xuất nhận lớp, ca được phân công, check-in/out, nội dung học, điểm danh/chấm bài/giao bài, gửi nghỉ/điều chỉnh công |
| TroGiang | TRO_GIANG | Ca hỗ trợ của mình, check-in/out, hỗ trợ điểm danh; không mặc định được sửa giáo án/chấm điểm |
| PhuHuynh | PHU_HUYNH | Chọn con; đăng ký khóa, phản hồi đề xuất, xem lịch/học vụ/đề bài/điểm/học phí, xin nghỉ cá nhân, thanh toán và nhận thông báo |

Khách chưa đăng nhập có thể để lại yêu cầu học/thông tin liên hệ theo đặc tả; API tiếp nhận đầy đủ còn phải triển khai.

Ma trận role_group_function có 5 cờ **view/add/edit/delete/download** trên8 phân hệ: QuanLyTaiKhoan, QuanLyNhanSu, TiepNhanYeuCau, QuanLyLopHoc, VanHanhBuoiHoc, ChamCongLuong, HocPhiThanhToan, BaoCaoThongKe. Đây là mã phân quyền, khác với6 module/21 feature tổ chức source.

Quyền chức năng phải đi cùng phạm vi dữ liệu: phụ huynh chỉ con mình; người dạy chỉ hồ sơ/phân công liên quan. Không để thay id trong URL để xem người khác. Nhân viên không mặc nhiên xem toàn bộ đơn giá/lương vì có quyền xem lớp. QuanLyNhanSu hiện chưa được seed cho giáo vụ; Admin cấp quyền phù hợp qua ma trận, code không tự cấp lại.

**Chỉ Admin được xếp lớp và quản trị tiền lương.** Đây là xác nhận mới thay phần giao giáo vụ xếp lớp/chốt lương trong Word/Figma cũ. Bản local 11/11 đã chặn xếp lớp legacy ngoài Admin và che các trường đơn giá/lương ở API hồ sơ, lớp và phân công ngoài Admin. Trigger/ID actor đi cùng xác thực web. Phạm vi theo cơ sở cần BE áp dụng ở từng truy vấn theo đặc tả và phân công, không tuyên bố mọi API cũ đã có đủ scope cơ sở.

<a id="quy-tac"></a>
## 3. Quy tắc nghiệp vụ đã chốt

### 3.1. Khóa học, học phí và gia đình

- Khóa là sản phẩm CRUD đăng ký độc lập: cơ bản học kỳ1, cơ bản năm học, nâng cao học kỳ2, gia sư1 kèm 1, ôn luyện chuyên. Tên chỉ là ví dụ; Admin sửa tên/nội dung/giá và bật/tắt đăng ký.
- Thu **trọn từng khóa**, không học phí tháng, kỳ thu hoặc gói trả góp trong luồng mới. “Học kỳ1 cơ bản” là tên khóa, không phải một đợt thu.
- Giá được snapshot lúc đăng ký, sửa giá khóa sau đó không đổi đăng ký/hóa đơn cũ. Một hóa đơn trọn khóa cho một đăng ký.
- Tự thôi học **không hoàn học phí**. Chứng từ lịch sử/sửa sai tài chính được bảo toàn; không biến cơ chế phiếu hoàn legacy thành quyền hoàn do thôi học.
- Giáo vụ chốt học phí/phát hành hóa đơn → phụ huynh nhận thông báo và thanh toán → Admin xác nhận tiền, Admin/giáo vụ cùng thấy kết quả.
- Admin xếp lớp **độc lập việc đóng tiền**, kể cả chưa có hóa đơn. Không đặt điều kiện “đã thanh toán mới xếp lớp”.
- Một học viên có đúng một phụ huynh đại diện; một phụ huynh có nhiều con. Chọn con phải thay cả phạm vi lịch, khóa, học phí và học vụ.

### 3.2. Lịch học, nghỉ và bù

- Giáo vụ/điều phối xếp lịch; không tự bỏ ngày lễ. Sinh buổi theo khoảng ngày được chọn và hiệu lực lịch tuần, không tự suy số buổi từ tên khóa.
- Người dạy/trợ giảng không trùng ca; phòng không trùng trong cùng cơ sở/ngày/khung giờ. Hai ca nối tiếp không bị coi là chồng giờ.
- Mỗi buổi tối đa một người dạy chính có hiệu lực; có thể phân công nhiều trợ giảng. Thêm/ghi danh không vượt sĩ số tối đa.
- Nghỉ cả lớp cần Admin duyệt. Nghỉ cá nhân theo đặc tả do giáo vụ duyệt. Nghỉ một học viên lớp nhóm không hủy buổi của những người khác.
- Phụ huynh và trung tâm tự liên hệ, thống nhất việc bù ngoài hệ thống. Giáo vụ nhập ngày/giờ/người dạy/học viên và đánh loại **bù**; không cần quy trình thương lượng/xin duyệt bù trên web.
- Không có hạn mức10 buổi, đếm số buổi bù còn lại hoặc phí bù. Đơn nghỉ có thể được liên kết nhưng không bắt buộc để xếp bù.
- Buổi bù cá nhân chỉ điểm danh/học vụ học viên được xếp; buổi gốc của lớp vẫn có thể diễn ra. Bù cả lớp vẫn tham chiếu buổi gốc đã hủy/dời theo ràng buộc DB.

### 3.3. Check-in/out và tiền công

- Chỉ bấm nút; lấy **giờ server**, đúng ca/người xác thực. Không GPS/ảnh, không quyền camera/vị trí, không nhận diện khuôn mặt. Có quản lý tại nơi dạy; minh chứng để mở rộng sau.
- Check-in sớm/checkout muộn không giới hạn, nhưng không tăng công ngoài giờ phân công. Giá trị cấu hình -1 nghĩa không giới hạn; cờ trễ tính ngay khi vào sau giờ bắt đầu, không miễn15 phút.
- Lưu riêng thời gian hiện diện và phút được tính công. Cần đủ check-in/out; quên checkout không tự tính đủ giờ, người dạy đề nghị điều chỉnh, Admin xử lý có dấu vết.

Với lịch18:00–20:00:

| Vào | Ra | Phút hiện diện | Phút công | Trễ |
| --- | --- | ---: | ---: | --- |
| 06:00 | 23:00 | 1020 | 120 | Không |
| 17:50 | 20:10 | 140 | 120 | Không |
| 17:50 | 19:30 | 100 | 90 | Không |
| 18:10 | 20:05 | 115 | 110 | Có |
| 18:10 | 19:30 | 80 | 80 | Có |

Phút công = max(0, phút giữa max(checkin, lịch_bắt_đầu) và min(checkout, lịch_kết_thúc)). TIMESTAMPDIFF(MINUTE) lấy số phút nguyên theo DB. Không mặc định mọi ca luôn2 giờ; dùng thời gian thực của lịch phân công. Không tự thêm phạt/thưởng do trễ.

- Admin gán đơn giá **tiền/giờ theo từng người**, chỉ Admin xem/sửa thông tin lương. Tiền từng ca = ROUND(đơn_giá_giờ×phút_công/60,0) VND theo fn_tien_cong.
- Tăng giá có hiệu lực từ lúc thay đổi; giữ ca đã dạy/đang dạy, cập nhật ca tương lai chưa bắt đầu. Lưu lịch sử, người đặt, thời điểm và audit.
- Chỉ Admin duyệt điều chỉnh, chốt công, trả lương và mở khóa. Giáo vụ không có quyền đó.
- Công đã chốt bị khóa. Cơ chế hiện có chỉ mở bảng đã chốt **chưa trả**, cần lý do; kỳ đã trả giữ chứng từ, chưa có quy trình điều chỉnh sau trả. Không tự mở hoặc sửa chứng từ đã trả.

### 3.4. Học vụ và bài tập

Một bài chấm/điểm mỗi buổi cho từng học viên. Điểm bài giấy0–10, mức tiếp thu1–5 nếu nhập. Bốn trạng thái điểm danh: có mặt, đi trễ, vắng có phép, vắng không phép. Bài tập làm trên giấy; phụ huynh tải đề PDF/Word để in, giáo viên chấm tại lớp và nhập điểm. Không có yêu cầu học sinh nộp bài online.

Nội dung buổi, bài giảng, đề giao về nhà và điểm bài chấm là dữ liệu khác nhau. ket_qua_hoc_tap giữ kết quả đánh giá theo thiết kế hiện có; không dùng nó để tạo thêm nhiều điểm bài chấm cho cùng buổi/học viên trái quy tắc trên.

<a id="luong-nghiep-vu"></a>
## 4. Quy trình chi tiết

### 4.1. Hồ sơ, tài khoản và đăng nhập

Admin tạo/quản lý tài khoản và nhóm quyền. users là hồ sơ con người; account có username, hash mật khẩu, nhóm và trạng thái. Hồ sơ nhân viên, chuyên môn và học viên liên kết riêng; user_id không đồng nghĩa nhan_su_id/hoc_vien_id/account_id.

Người dùng đăng nhập → kiểm tra bcrypt/tài khoản active (hoặc xác minh Google ID token RS256 qua `POST /api/auth/google` khớp đúng `GOOGLE_CLIENT_ID`, `iss`, `exp`, `email_verified=true` và `users.email` hiện có, không tự tạo tài khoản/vai trò) → phát JWT trong cookie `HttpOnly` `educenter_session` (phiên ngắn `JWT_EXPIRES_IN` mặc định 8h, hoặc tối đa 7 ngày qua `JWT_REMEMBER_EXPIRES_IN` khi chọn Ghi nhớ đăng nhập; không lưu access token vào `localStorage`) → mỗi request kiểm tra lại account/nhóm/quyền/scope → điều hướng đúng cổng. Logout lưu hash token bị thu hồi, xóa cookie và gọi `disableAutoSelect()` cho Google One Tap; đổi mật khẩu làm phiên cũ mất hiệu lực. Không trả password_hash trong API. Không dùng màn chọn vai trò của prototype làm cơ chế phân quyền thật.

### 4.2. Đăng ký khóa và nhu cầu ghép người dạy

1. Admin quản lý khóa/mức phí. Khóa inactive không nhận đăng ký mới; việc đổi giá không viết lại lịch sử.
2. Phụ huynh chọn con và khóa. BE xác minh quan hệ phụ huynh–học viên, ghi dang_ky_khoa_hoc và snapshot giá, ban đầu cho_xep_lop.
3. Nếu cần tìm người dạy, khách/phụ huynh để lại nhu cầu, môn/khối/khu vực/khung giờ/ngân sách; lưu yeu_cau_hoc + yeu_cau_lich. Yêu cầu mới có thể chưa có nhân viên phụ trách.
4. Giáo vụ lọc chuyên môn môn/khối, khu vực, lịch rảnh, xung đột lịch và ngân sách có đơn vị rõ ràng. Không để lộ giá lương cá nhân qua màn ghép cho người ngoài Admin; giá học phí đề xuất là dữ liệu khác.
5. Giáo vụ tạo de_xuat_nhan_su; người dạy và phụ huynh phản hồi riêng cho/dong_y/tu_choi, lưu lý do đúng bên/thời điểm/actor. Hai bên đồng ý mới chuyển sang bước chốt người dạy theo đặc tả.
6. Admin xếp lớp/ghi danh khóa. Giáo vụ tiếp tục xếp lịch. Không tự tạo lớp bằng quyền Giáo vụ chỉ vì hai bên đã đồng ý đề xuất.

Luồng tuyển sinh/điều phối được triển khai trong feature Admissions, hợp đồng tại mục 12.2. Đăng ký khóa từ cổng phụ huynh và các màn phản hồi riêng thuộc phạm vi thành viên phụ trách cổng đó.

### 4.3. Chốt học phí, thông báo và thanh toán

1. Giáo vụ đối chiếu khóa/đăng ký, lập hoa_don nhap gắn dang_ky_khoa_hoc_id, tổng bằng hoc_phi_snapshot, không cần giả tháng/năm hoặc lớp để lập hóa đơn.
2. Khi phát hành hóa đơn, lưu người và thời điểm phát hành. DB tạo thông báo theo hóa đơn. Phụ huynh xem trên web, worker xử lý email nếu được cấu hình.
3. Phụ huynh mở hóa đơn của đúng con. BE tạo giao_dich_truc_tuyen với số dư phải thu, VND, mã yêu cầu duy nhất, provider/order id khi có; khởi tạo chưa phải tiền đã nhận.
4. Phụ huynh thanh toán qua adapter ngân hàng/cổng thật ở bước tích hợp. Redirect từ trình duyệt hoặc bấm “đã chuyển” chỉ để hiển thị/chờ đối soát, không được tự tăng da_thu.
5. Webhook phải kiểm chữ ký, merchant, order, amount, currency và kết quả với provider trước xử lý. su_kien_thanh_toan lưu provider/event unique + hash payload; lưu event không tự sinh phiếu thu.
6. Admin đối soát tiền và xác nhận giao dịch cho_xac_nhan. sp_xac_nhan_giao_dich khóa hóa đơn rồi giao dịch, tạo một phiếu thu, cập nhật số dư/trạng thái, audit trong transaction. Gọi lại cùng giao dịch trả phiếu cũ, không thu hai lần.
7. DB tạo thông báo cho phụ huynh, Admin và giáo vụ active. Các bên xem phiếu thu/kết quả; trạng thái hóa đơn theo tiền thật đã ghi nhận.

Hóa đơn có nhap/chua_thanh_toan/mot_phan/da_thanh_toan/huy. Chứng từ legacy vẫn có thể gồm nhiều giao dịch/thu một phần; đó không phải chính sách chia kỳ mới. Yêu cầu online mới phải bằng số dư còn phải thu. Giao dịch có khoi_tao/cho_xac_nhan/thanh_cong/that_bai/het_han/huy; giao dịch kết thúc không sửa tiền hoặc kích hoạt lại. Thử lại tạo yêu cầu mới có kiểm tra số dư.

Không thu vượt phải thu; hoàn/hủy phiếu không làm số dư âm. Phiếu không xóa cứng hoặc sửa danh tính/số tiền; dùng trạng thái hủy, có người/thời điểm/lý do. Hóa đơn đã có chứng từ không chuyển sang học viên/kỳ khác. Tự thôi học không phát sinh hoàn khóa. Cơ chế đối soát sửa sai khác không tự thêm thành chính sách hoàn mới.

### 4.4. Admin xếp lớp và giáo vụ xếp lịch

Admin chọn lớp đúng khóa, học viên/đăng ký, ngày vào/trạng thái → kiểm tra khóa–học viên, trùng ghi danh và sĩ số → ghi lop_hoc_vien cùng xep_boi/xep_luc. Cho phép thực hiện trước/sau thanh toán.

Giáo vụ chọn lịch tuần, người dạy, cơ sở/phòng, ngày hiệu lực → lưu lich_hoc → xem khoảng sinh → gọi sp_sinh_buoi_hoc(lop_id,tu,den). DB sinh buoi_hoc và phân công chính từ người dạy của lớp, chụp đơn giá giờ theo người. Không sinh trước ngày khai giảng/sau ngày kết thúc/ngoài hiệu lực lịch; sinh lặp không tạo buổi trùng khóa lớp/ngày/giờ. Thứ2=2…Chủ nhật=8.

Trùng phòng kiểm theo cơ sở/phòng/ngày/khung giờ; phòng NULL không coi là một phòng chung của các lớp tại nhà/online. Phân công trùng người bị chặn cả vai trò chính và trợ giảng. Không tự gán lại người đã bị gỡ hoặc tự bỏ lễ. Sửa lịch sau check-in hoặc dời vào kỳ công khóa bị bảo vệ; phải dùng thao tác điều chỉnh hợp lệ, không sửa lén snapshot.

### 4.5. Một buổi học từ đầu đến cuối

1. Người dạy/trợ giảng mở ca của mình, bấm check-in; BE dùng giờ server, ghi checkin_luc và đánh trễ theo lịch. Không ảnh/GPS.
2. Người dạy giảng bài, chấm bài giấy; cuối buổi nhập chung trên một màn hình: chủ đề/nội dung/bài giảng của buoi_hoc, điểm danh/điểm/nhận xét của so_theo_doi_buoi_hoc và đề giao về nhà ở bai_tap.
3. Trợ giảng chỉ thao tác phạm vi hỗ trợ điểm danh; quyền sửa nội dung/điểm phải được chặn ở BE.
4. Bấm checkout, ghi giờ server. DB giữ phút hiện diện và phút công trong lịch. BE phải chuyển trạng thái buổi/phân công/công nhất quán; chỉ có timestamp chưa đủ coi ca hợp lệ đã hoàn thành.
5. Phụ huynh chọn con → xem “Hôm nay học gì”, lịch, điểm/nhận xét, tải đề bài/bài giảng. Không xem học viên khác bằng đổi id.

Học vụ phải đúng học viên thuộc lớp trong ngày học. Buổi bù cá nhân chỉ ghi cho học viên đã được xếp. Bài tập chấm nếu liên kết phải cùng lớp; UNIQUE buổi/học viên ngăn hai bản bài chấm.

### 4.6. Nghỉ cá nhân, nghỉ cả lớp và học bù

Nghỉ cá nhân: phụ huynh gửi cho con hoặc người dạy gửi cho ca của mình → don_xin_nghi cho_duyet → giáo vụ/Admin duyệt hoặc từ chối có dấu vết. Không hủy buổi nhóm vì một học viên nghỉ.

Nghỉ cả lớp: tạo yeu_cau_nghi_lop → chỉ Admin duyệt/từ chối → nếu duyệt, cập nhật buổi hủy và metadata; vẫn tôn trọng công khóa. Giáo vụ không dùng màn xác nhận hủy để tự duyệt nghỉ lớp.

Học bù: sau khi hai bên liên hệ/chốt ngoài web, giáo vụ tạo buoi_hoc loai=bu, buoi_goc_id, ngày/giờ/phân công; bù cá nhân pham_vi_bu=ca_nhan và ghi hoc_bu_hoc_vien. Có thể để don_xin_nghi_id NULL. Bù cả lớp dùng pham_vi_bu=ca_lop và buổi gốc đã hủy/dời. Không tự hủy buổi gốc lớp nhóm cho bù cá nhân, không sinh hóa đơn/thu phí/hạn mức. Nếu đổi/hủy lịch, cập nhật theo quyền và ràng buộc lịch/công, thông báo thay đổi khi BE thông báo được triển khai.

### 4.7. Điều chỉnh công, tăng giá giờ, chốt và trả lương

Người dạy gửi dieu_chinh_cong kèm ca, giờ cũ/mới, lý do → Admin duyệt/từ chối. Một đơn đã duyệt không tự thay giờ chỉ nhờ có trạng thái; service BE phải áp dụng thay đổi giờ, trạng thái và audit trong thao tác nhất quán, xử lý kỳ khóa trước.

Admin đổi đơn giá qua sp_dat_don_gia_gio(nhan_su_id,gia,admin_id): khóa người, ghi lịch sử hiện tại, sửa giá chuẩn và phân công tương lai chưa bắt đầu. Ca đã dạy/đã check-in giữ giá. Nếu ca tương lai thuộc kỳ khóa, rollback để Admin xử lý khóa trước, không cập nhật nửa chừng.

Chốt tháng: Admin chọn người/tháng/năm → sp_chot_cong kiểm khoảng kỳ, thiếu checkout, công chờ/đơn điều chỉnh chờ, snapshot NULL và trạng thái hợp lệ → tổng hợp so_phut_tinh_cong, tiền theo snapshot, số buổi/bù/trễ/vắng → gắn bang_cong_id vào ca hợp lệ → da_chot + người/thời điểm/audit. Không âm thầm bỏ công hợp lệ có trạng thái ca/buổi chưa khớp.

Chi trả: Admin ghi da_tra từ da_chot, tra_boi/luc/ngay_tra và mã đối chiếu nếu có; lưu số tiền quyết toán. Mô hình hiện có một lần trả/bảng công, chưa có chứng từ trả lương nhiều đợt. Kỳ đã trả không sửa số tiền/actor/kỳ hoặc tự mở lại.

Mở khóa: sp_mo_khoa_cong(id,admin,ly_do) chỉ nhận da_chot chưa trả, chuyển mo và ghi dấu vết. Ca được giữ liên kết để tổng hợp lại; khi chốt lại, procedure chọn lại các ca hợp lệ, không cộng trùng. Quyền mở khóa thuộc Admin không có nghĩa được bỏ ràng buộc kỳ đã trả.

### 4.8. Thông báo, email, audit và báo cáo

Thông báo web lưu thong_bao; trạng thái đọc tự tính từ doc_luc, không ghi trực tiếp da_doc. Có khóa chống trùng theo người/nguồn; DB 005 sinh thông báo phát hành hóa đơn/phiếu thu. Các sự kiện phân công/đổi lịch/đơn nghỉ/học vụ sẽ do BE tạo phù hợp.

Worker `php spark educenter:email-worker` lấy thông báo cần gửi, gửi qua SMTP và lưu trạng thái, lỗi và lần thử tiếp theo. Mailpit dùng để kiểm tra local. Production cần SMTP và lịch chạy riêng.

Audit lưu người thao tác, đối tượng, hành động và dữ liệu trước/sau đã che thông tin nhạy cảm. Kiểm tra phiên dựa trên `account.session_version` và `account.revoked_tokens_json`. Chỉ Admin xem lương. Báo cáo hỗ trợ CSV và XLSX.

<a id="kien-truc"></a>
## 5. Cấu trúc mã nguồn và MVC

Manifest [shared/modules.json](../shared/modules.json) là danh sách chuẩn 6 module / 22 feature:

| Module | Feature |
| --- | --- |
| Administration | Auth, Permissions, Staff, Catalog, Audit |
| People | Students, Teachers, Tutors, Parents, Assistants |
| Academic | Admissions, AcademicAffairs, Classes, Scheduling, Attendance, LeaveRequests, MakeupClasses |
| Finance | Tuition, Timekeeping, Payroll |
| Communication | Notifications |
| Reporting | Dashboard |

Backend: `backend/app/Modules/<Module>/Features/<Feature>/`; frontend: `frontend/src/modules/<module>/features/<feature>/`. PHP PascalCase theo PSR-4, URL lowercase/kebab-case, ví dụ /api/academic/leave-requests. Chưa triển khai feature thì giữ TODO/status planned; không viết nội dung giả để báo hoàn thành.

Trong feature: Controller nhận HTTP/MVC; Service điều phối nghiệp vụ/transaction; Repository truy vấn bind tham số; Model ánh xạ trường camelCase; Validator kiểm tra input; Filter kiểm tra quyền; Routes.php khai báo route; Views/ khi có màn MVC. Không đặt SQL trong view, không nhân đôi logic Teachers/Tutors.

app/Shared gồm Access (JWT/RBAC/scope), Store (session DB/transaction/procedure), Input, ApiController/ApiException/ApiFilter. app/Config ghép routes từ manifest, tắt auto-route. backend/public là document root; Composer/config/env nằm ngoài public. Frontend shared giữ component/style/service dùng chung; shared/ gốc có manifest và hằng số trình duyệt.

Compose local bind repo và dùng DB hiện có; image release chứa backend/shared, frontend/src và vendor, không đưa DB/Word/demo/secret vào public image. Phần reference đã được giữ nguyên byte để tham khảo, không phải chương trình triển khai.

<a id="database"></a>
## 6. Thiết kế database

Nguồn thực thi: [schema.sql](../database/schema.sql), [install-order.json](../database/install-order.json), routines/, triggers/, migrations/, seeders/, checks.sql. Hiện có **45 bảng, 110 khóa ngoại khai báo trong bảng, 5 function, 15 procedure và 57 trigger**. Cột/PK/FK/check/index đầy đủ ở [mục 13](#tu-dien-du-lieu); code SQL là căn cứ khi thay đổi.

| Nhóm dữ liệu | Bảng |
| --- | --- |
| Danh tính/quyền | users, account, role_group, function, role_group_function |
| Danh mục/cơ sở/cấu hình | mon_hoc, cap_lop, khu_vuc, co_so, cau_hinh |
| Hồ sơ | nhan_vien, nhan_su_chuyen_mon, hoc_vien |
| Năng lực/địa bàn/lịch rảnh | nhan_su_mon, nhan_su_khu_vuc, nhan_su_lich_ranh |
| Tuyển sinh/ghép | yeu_cau_hoc, yeu_cau_lich, de_xuat_nhan_su |
| Tuyển ca | de_xuat_tuyen_ca, ung_tuyen_ca |
| Khóa/đăng ký/giá giờ | khoa_hoc, dang_ky_khoa_hoc, lich_su_don_gia_gio |
| Lớp/lịch/ca | lop_hoc, lop_hoc_vien, lich_hoc, buoi_hoc, phan_cong_buoi_hoc |
| Đơn và bù | don_xin_nghi, yeu_cau_nghi_lop, hoc_bu_hoc_vien, dieu_chinh_cong |
| Học vụ | bai_tap, so_theo_doi_buoi_hoc, ket_qua_hoc_tap |
| Tiền | bang_cong_thang, hoa_don, hoa_don_chi_tiet, thanh_toan, giao_dich_truc_tuyen, su_kien_thanh_toan |
| Hệ thống | thong_bao, audit_log, schema_migrations |

Quan hệ chính:

```text
users(phụ huynh) 1 ── n hoc_vien
hoc_vien 1 ── n dang_ky_khoa_hoc n ── 1 khoa_hoc
khoa_hoc 1 ── n lop_hoc 1 ── n lop_hoc_vien ── dang_ky_khoa_hoc
lop_hoc 1 ── n lich_hoc 1 ── n buoi_hoc
buoi_hoc 1 ── n phan_cong_buoi_hoc ── users(người dạy)
buoi_hoc 1 ── n so_theo_doi_buoi_hoc ── hoc_vien
buoi_hoc(loại bù cá nhân) 1 ── n hoc_bu_hoc_vien ── hoc_vien
dang_ky_khoa_hoc 1 ── 0..1 hoa_don 1 ── n thanh_toan
hoa_don 1 ── n giao_dich_truc_tuyen 1 ── n su_kien_thanh_toan
giao_dich_truc_tuyen ── 0..1 thanh_toan (mỗi phiếu chỉ gắn một giao dịch)
bang_cong_thang 1 ── n phan_cong_buoi_hoc (khi chốt)
```

user/account là1:1 khi có account; không chia bảng người dạy theo từng cổng. Khóa học khác lớp học: mua khóa ghi giá đăng ký, Admin xếp vào lớp phù hợp, không chờ đóng tiền. Một lớp có nhiều học viên; lịch tuần khác từng buổi cụ thể; ca của từng người nằm ở bảng phân công.

### 6.1. Snapshot và dữ liệu legacy

- dang_ky_khoa_hoc.hoc_phi_snapshot giữ giá đăng ký; phan_cong_buoi_hoc giữ đơn giá/cách tính và khung giờ lịch.
- so_phut_thuc_te là hiện diện; so_phut_tinh_cong là phút trả lương. quy_tac_cong=3 giữ lịch sử003; ca mới=4. Sửa giờ theo thao tác kiểm soát sẽ dùng quy tắc mới, không chạy migration để tính lại mọi ca cũ.
- Hóa đơn trọn khóa dùng dang_ky_khoa_hoc_id, không lớp/tháng/năm giả. Hóa đơn legacy vẫn có lop_hoc_vien_id/thang/nam. CHECK buộc đúng một nguồn; gán cả hai hoặc bỏ cả hai bị chặn.
- Trường theo tháng/buổi/GPS còn trong schema để bảo toàn dữ liệu gốc, không phải chính sách mới. Lớp cũ chưa gắn khóa giữ NULL để đối chiếu, không tự suy tên/giá.
- Dấu vết lịch sử chưa biết giữ NULL; check báo CAN_XAC_NHAN. Không điền giá/actor/thời gian giả bằng giá hiện tại hoặc người lập.
- Cột tự tính gồm so_phut_thuc_te, so_phut_tinh_cong, phai_thu, thuc_nhan, day_chinh_key, da_doc. Không để API ghi đè kết quả tự tính.

### 6.2. Toàn vẹn và trách nhiệm ứng dụng

DB bảo vệ khóa ngoại, miền giá trị, số dư, sĩ số, chồng lịch, một người dạy chính, một bài chấm, snapshot và kỳ khóa. API vẫn phải xác thực actor, phạm vi con/ca/cơ sở, chống IDOR, kiểm tra input, lọc dữ liệu lương và xác minh thanh toán thật. Truyền user_id của Admin vào procedure không chứng minh người gọi là Admin.

Kết nối ghi READ COMMITTED, transaction ngắn, khóa đúng thứ tự, retry toàn giao dịch khi deadlock. Procedure có START TRANSACTION/COMMIT riêng phải CALL độc lập ngoài transaction caller: sinh buổi, đổi giá giờ, chốt/mở công, xác nhận giao dịch. Các helper được gọi trong trigger dùng transaction hiện tại. Bộ test hiện không thay kiểm chứng tải đồng thời hoặc diễn tập hạ tầng production.

<a id="sql-lifecycle"></a>
## 7. Luồng cài đặt, nâng cấp và xử lý SQL

### 7.1. Thứ tự cài DB mới

run.ps1 -Action init chỉ nhận database rỗng: tạo DB nếu thiếu → schema.sql → ghi 001–008 applying → nạp **đúng manifest** → seeders/001_reference.sql →004_business_policy.sql →005_operations_policy.sql → đánh dấu applied. Sau đó Action check chạy checks.sql. Không chạy ALTER migration trên schema mới đã ở 008.

Manifest hiện hành theo thứ tự:

1. routines/functions.sql
2. routines/helpers.sql
3. routines/business_rules.sql
4. routines/payments.sql
5. routines/procedures.sql
6. triggers/timekeeping.sql
7. triggers/classes.sql
8. triggers/scheduling.sql
9. triggers/academic.sql
10. triggers/tuition.sql
11. triggers/payroll.sql
12. triggers/business_rules.sql
13. triggers/payments.sql

Routine/helper phải có trước trigger gọi nó. Không tạo thêm file SQL gộp trùng để bảo trì hai nguồn khác nhau.

### 7.2. Nâng DB cũ

Backup/restore thử → preflight theo baseline → migrations còn thiếu từ 001 đến 008 → nạp module mới → policy giới hạn đúng phần cần đổi → applied chỉ với bản ghi applying → checks. Không reseed toàn bộ ma trận quyền vào DB đã có người dùng. Đã ở 008 thì migrate chỉ kiểm tra, giữ dữ liệu và applied_at; version lạ hoặc applying thì dừng.

MySQL DDL tự COMMIT, không có cam kết rollback cả migration. Lỗi giữa chừng cần đọc tiến độ/backup và sửa có kế hoạch, không xóa marker, --force hoặc import schema.sql đè DB cũ. SQL gốc ở reference/database/schema-original.sql có DROP DATABASE, chỉ tham khảo.

### 7.3. Seeder và cấu hình

| File | Mục đích/điều kiện |
| --- | --- |
| 001_reference.sql | Danh mục/quyền chuẩn, chạy DB mới; không ghi đè quyền DB cũ |
| 002_demo.sql | Dữ liệu8 users cho DB `_test`, account locked; không nạp vào DB làm việc |
| 004_business_policy.sql | Chỉ Admin công/lương, ngưỡng trễ0 |
| 005_operations_policy.sql | checkin_truoc_phut=-1, checkout_sau_phut=-1, checkin_minh_chung=khong |

han_nhap_bao_cao_gio hiện24 theo reference. Admin nhập tên, nội dung và học phí trọn khóa trên cổng quản trị; cấu hình vận hành được quản lý riêng với thông tin xác thực.

### 7.4. Luồng SQL khi ứng dụng hoạt động

Đăng ký → trigger lấy giá active của khoa_hoc và snapshot → hóa đơn đúng nguồn/giá → phát hành tạo thông báo. Online intent → kiểm phụ huynh/số dư/khóa chống trùng → event được xác minh ở BE → Admin confirm → phiếu thu → trigger cập nhật da_thu/trạng thái và thông báo các bên.

Xếp lớp → khớp khóa/học viên + Admin actor + sĩ số → lịch tuần → sinh buổi/phân công → chụp giá giờ/lịch → check-in/out tạo phút công/cờ trễ → học vụ đúng học viên → Admin chốt gắn khóa công. Đơn nghỉ/bù đi quan hệ riêng, không tự sinh phí hoặc đổi trạng thái tài chính.

Action check đọc số object/version và dữ liệu vi phạm: lệch số dư, sai kỳ/người công, vượt sĩ số, học vụ khác lớp, thiếu snapshot, quyền lương ngoài Admin, giao dịch lệch phiếu. CAN_XAC_NHAN là dữ liệu cần đối chiếu, như lớp cũ chưa gắn khóa/actor chưa rõ hoặc phụ huynh hiện tại khác người thanh toán lịch sử; không mặc định sửa/xóa chúng.

<a id="api"></a>
## 8. API hiện có và quy ước BE

| Nhóm | Route/thao tác đang có |
| --- | --- |
| Health/manifest | GET /api/health, /health, /api |
| Auth | /api/auth hoặc /api/administration/auth: POST login/logout, GET me, GET/PUT me/profile, PUT/POST change-password |
| Google | GET `/api/auth/google/config`, POST `/api/auth/google` |
| SePay | GET `/api/finance/tuition/sepay/status`, POST `/api/finance/tuition/sepay/webhook` |
| Phụ huynh | /api/people/parents: GET/POST, GET/PUT /:id |
| Học viên | /api/people/students: GET/POST, GET/PUT/DELETE /:id; DELETE soft delete |
| Người dạy | /api/people/teachers, /api/people/tutors: GET/POST, GET/PUT /:id, GET /match |
| Lớp/ghi danh | /api/academic/classes: GET/POST, GET/PUT /:id, GET/POST /:id/enrollments, PUT /:id/enrollments/:enrollmentId |
| Lịch | /api/academic/scheduling: GET/POST weekly, GET sessions, POST generate-sessions, POST sessions/:id/assign, PUT sessions/:id |
| Danh mục/quyền | /api/administration/catalog và /permissions, chi tiết mục 12 |
| Status | /api/:module/:feature/status, ready/planned theo feature đăng ký |

API nghiệp vụ dùng Authorization: Bearer, ngoại trừ login/health/manifest/status và route public được khai báo rõ. Thành công `{success:true,data:...}`, tên trường camelCase; lỗi success=false, code/message; 401 phiên sai,403 thiếu quyền,404 không thấy/ngoài scope,409 trùng/xung đột,400 vi phạm nghiệp vụ. SQL SIGNAL45000 được ánh xạ BUSINESS_RULE_VIOLATION, lỗi server không trả SQL/password cho client.

Routes.php/module và app/Config/Routes.php mới là căn cứ route đã triển khai. Word có endpoint minh họa và tên controller cũ; không dùng chúng như tài liệu API chạy được. Các API mới của Admin, Giáo vụ, Phụ huynh và Giáo viên được liệt kê tại mục 12. Adapter checkout/webhook payOS đã có mã và kiểm thử giả lập; cần cấu hình kênh và nghiệm thu thực tế. Worker email và cổng Gia sư/Trợ giảng tiếp tục cần triển khai. status planned không phải chức năng đã xong; health200 chỉ xác nhận PHP/MySQL.

<a id="figma"></a>
## 9. Figma và giao diện

[Thiết kế chỉnh sửa được](https://www.figma.com/design/O6RLoIjTYy72BU8OmWN7kz/EduCenter-ERP?node-id=33-870) · [Prototype](https://www.figma.com/proto/O6RLoIjTYy72BU8OmWN7kz/EduCenter-ERP?node-id=33-870&page-id=0%3A1&starting-point-node-id=33%3A870&scaling=scale-down&content-scaling=fixed).

Bản thiết kế có các cổng Admin/Giáo vụ/Giáo viên/Gia sư/Trợ giảng/Phụ huynh. Lần hoàn thiện04/11 đã thêm162 frame gồm màn, form, trạng thái và mục lục, không phải162 chức năng độc lập. Rà soát08/11 thấy177 frame cấp đầu, gồm cả15 frame gốc/components. Phong cách Inter, teal#0d9488, sidebar#171717, nền#f5f5f5, desktop1440.

Phần cũ dùng đặc tả trước004/005, cần cập nhật:

- Thêm CRUD khóa, phụ huynh chọn con/khóa/đăng ký và lịch sử đăng ký.
- Thêm thanh toán online, chờ xác nhận/thành công/thất bại/hết hạn/thử lại; Admin đối soát và giáo vụ xem kết quả.
- Thêm form/lịch sử đơn giá giờ và duyệt nghỉ cả lớp của Admin; báo cáo chi tiết có lọc/in/xuất.
- Chuyển xếp lớp/ghi danh, duyệt/chốt/trả công từ Giáo vụ sang Admin; ẩn đơn giá/tiền lương khỏi cổng khác.
- Chuyển học phí tháng/buổi sang trọn khóa; không tự hoàn khi thôi học.
- Check-in bỏ GPS/ảnh/cửa sổ30 phút/ngưỡng trễ15 phút, phân biệt phút hiện diện/phút công; lịch bù không bắt buộc đơn đã duyệt, không phí/hạn mức.
- Thêm nội dung thông báo học phí khóa/nhận tiền/xếp lớp; nối prototype theo luồng mới và kiểm tra responsive khi triển khai.

Lần rà soát đọc trực tiếp danh mục và nhóm màn khóa/học phí; nội dung công/lương/check-in/bù đối chiếu thêm bản thiết kế đã lưu do công cụ Figma chạm hạn mức. Chưa chỉnh canvas theo005. Không coi Figma là FE đã kết nối DB. Demo HTML lưu ở docs/demo/index.html dùng localStorage và dữ liệu mô phỏng; giữ để tham khảo giao diện, không dùng làm backend.

<a id="tien-do"></a>
## 10. Tiến độ, kiểm chứng và phần tiếp theo

Ngày 14/11/2026, web dùng chung trang đăng nhập gốc `/login` và địa chỉ làm việc `/app` cho sáu vai trò. PHP xác thực cookie phiên và quyền hiện hành trước khi chọn giao diện Admin/Giáo vụ/Phụ huynh. Ngày 17/11/2026 bổ sung cổng Giáo viên theo tám màn trong index, chi tiết tại mục 12.6. Ngày 22/11/2026 bổ sung cổng Trợ giảng (vai trò `TRO_GIANG`) với feature `assistants` độc lập, đồng bộ giao diện cổng Giáo viên theo DB 005/006 (chi tiết tại mục 12.7). Ngày 23/11/2026 hoàn thiện cổng Gia sư (vai trò `GIA_SU`) đồng bộ giao diện và chức năng với cổng Giáo viên, đồng thời áp quy tắc Giáo vụ chỉ xếp ca và tuyển Gia sư cho lớp kèm gia sư (`kem_1_1`, `kem_1_2`), chi tiết tại mục 12.8. F5 giữ phiên hợp lệ; đăng xuất thu hồi JWT, xóa cookie và quay về `/login`. Frontend được phục vụ qua PHP cùng origin; các API nghiệp vụ vẫn yêu cầu Bearer JWT và kiểm tra quyền ở backend.

Ngày 18/11/2026 bổ sung và đồng bộ menu hồ sơ, sửa thông tin cá nhân, đổi mật khẩu cho Giáo vụ, Giáo viên, Gia sư, Trợ giảng và Phụ huynh.

| Phần | Đã có | Còn phải làm |
| --- | --- | --- |
| DB/server | Schema 008, Docker PHP/MySQL, kiểm tra nâng cấp và khôi phục | Đối chiếu phiên bản DB và mã triển khai trước khi phát hành |
| PHP nền | Auth/JWT/scope, hồ sơ, lớp/lịch, matching, Catalog/Permissions; Admin-only xếp lớp và che lương ở các API liên quan | Tiếp tục kiểm chứng scope theo từng luồng/cơ sở khi nghiệm thu |
| Administration | Cổng Admin 10 màn theo prototype đã chốt, khóa/cấu hình, tài khoản/quyền, nhân sự/hồ sơ, audit | Nghiệm thu cùng chủ đồ án |
| Khóa/tuyển sinh | CRUD khóa, giữ giá đăng ký, Admin xếp lớp độc lập tiền; Admissions tiếp nhận, ghép, đề xuất, API phản hồi theo người và bàn giao Admin | Nghiệm thu đăng ký khóa theo phạm vi Phụ huynh |
| Học vụ/nghỉ/bù | Admin giám sát và duyệt nghỉ cả lớp; Giáo vụ xem lịch/lớp/sĩ số, xếp/sửa ca (chặn xếp Gia sư thuần vào lớp nhóm), đăng tuyển ca/duyệt ứng tuyển, duyệt nghỉ cá nhân và lưu bù theo thỏa thuận | Kiểm thử nghiệm thu liên thông đa vai trò |
| Học phí và công lương | Hóa đơn trọn khóa, VietQR, SePay, payOS, đối soát Admin, chốt công và chi trả | Nghiệm thu thanh toán thật khi được phép |
| Thông báo | Dữ liệu, trigger học phí (`co_gui_email=1`), SMTP/Mailpit, thông báo web theo người dùng, Worker CLI (`php spark educenter:email-worker`) với template HTML tiếng Việt, nhắc lịch chống trùng, claim `SKIP LOCKED` + lease và retry backoff | Cấu hình SMTP thật và bật cron/Task Scheduler khi triển khai public |
| FE | Đủ 6 cổng kết nối API PHP/MySQL thật: Admin, Giáo vụ, Phụ huynh, Giáo viên, Gia sư, Trợ giảng; màn hình `Báo cáo & Xuất dữ liệu` cho Admin; dùng chung `AccountUI` cho hồ sơ/lịch rảnh; giao diện gốc ở docs/demo/index.html | Kiểm thử nghiệm thu trình duyệt và responsive cuối kỳ |
| Báo cáo/nộp bài | Dashboard Admin, 3 báo cáo chi tiết (Chuyên cần, Doanh thu khóa học & cơ sở, Hiệu suất lớp) kèm xuất CSV (UTF-8 BOM) và Excel `.xlsx` (`openspout/openspout`) chống formula injection, in phiếu công/lương và lịch đang lọc | Kịch bản trình diễn cuối kỳ |

**Bản kiểm chứng ngày 20/12/2026 (đợt sửa UI/UX & hoàn thiện Ưu tiên 2)**

Tiếp nối các commit nền `580778e` (33 file TV1/TV2), `47b956a` (5 file sửa bổ sung) và `afba8ba` (đồng bộ tài liệu) trên nhánh `develop`, đợt cập nhật này đã khắc phục toàn bộ 16 vấn đề UI/UX (`UX-01`–`UX-16`) và hoàn thiện 9 hạng mục Ưu tiên 2 mà không cần migration phá vỡ schema `008_security_perf`. Mốc này phản ánh bản local; cần đối chiếu riêng sau khi push/deploy lên Railway.

| Luồng | Hành vi cần giữ & đã bổ sung |
| --- | --- |
| Tài khoản & Công khai | Phụ huynh đăng ký bằng email thật; Google Sign-In xác minh ở server; không tái sử dụng mật khẩu hiện tại. Admin duyệt ẩn/hiện giáo viên công khai trên trang chủ (`PUT /api/administration/staff/{id}/public-visibility`, lưu qua `cau_hinh.public_hidden_teacher_ids`). |
| Trang chủ & Cấu hình | Bộ lọc khóa học theo môn học thật (`Tất cả` + từng môn theo liên kết `lop_hoc`/tên khóa, giữ carousel + trạng thái trống), sửa vạch nhấn `.l-sec-head > div:first-child::before`, và cấu hình hotline/email trung tâm (`hotline_trung_tam`, `email_trung_tam`) hiển thị tại khu vực liên hệ & footer. |
| Nghỉ cả lớp & Đổi lịch | Chặn duyệt nghỉ cả lớp (`409 SESSION_NOT_UPCOMING` / `SESSION_HAS_ATTENDANCE` / `SESSION_HAS_LOG`) khi buổi đã diễn ra, đã check-in hoặc có sổ buổi học (`UX-01`). Hỗ trợ lý do đổi lịch nhiều dòng (`UX-03`), chặn đổi lịch trùng ngày/giờ cũ (`UX-04`), tự đồng bộ giờ gốc khi đổi ca (`UX-05`), phân biệt nhãn duyệt Đổi giờ / Báo bận Trợ giảng (`UX-06`) và giữ nháp lý do khi đổi loại đơn (`UX-11`). |
| Lịch & Tiến trình Phụ huynh | Tải lịch theo cửa sổ ngày `tuNgay`/`denNgay` không cắt mất lịch gần nhất khi có >50 buổi tương lai + danh sách `leaveEligibleSessions` riêng (`UX-02`), khóa nút gửi khi 0 buổi đủ điều kiện (`UX-13`), biểu đồ tiến trình học tập SVG (điểm + mức tiếp thu + phân bố chuyên cần) và tự động cập nhật trạng thái thanh toán QR (SePay/payOS/đối soát thủ công, nhận biết trạng thái tab hiển thị). |
| Tuyển sinh & Vận hành | Gợi ý ghép người dạy theo điểm phù hợp 0–100 (`diemPhuHop`, `nhanPhuHop`, `lyDoPhuHop`, `soCaSapToi`). Hỗ trợ tìm mã `PH-<id>` (`UX-09`), giữ bộ lọc sau khi sửa (`UX-10`), xóa dòng cũ khi tìm kiếm lỗi (`UX-07`), hộp thoại chốt công cá nhân nêu rõ nhân sự/số giờ/tiền (`UX-08`), mở form lịch rảnh không báo trùng sớm (`UX-12`), mã lỗi `409` cụ thể khi trùng mã khóa/môn/cơ sở (`UX-14`), tìm kiếm bỏ dấu tiếng Việt & hiển thị `CN` thay `T8` (`UX-15`), cố định cột thao tác trên mobile `375×812` (`UX-16`). |
| Sổ buổi học, Gợi ý AI & Worker | Hai trạng thái vắng đều khóa điểm, nhận xét bài tập, mức tiếp thu và thái độ. Ca chưa Check-in (chưa tới giờ dạy) tự động ẩn nút Ghi sổ trên danh sách, khóa nút Mở sổ buổi học trên Chi tiết ca và hiển thị thẻ hướng dẫn Check-in nếu truy cập trực tiếp; thiết kế lại khu vực tải tệp tài liệu chuẩn bị buổi học dạng khung kéo-thả hiện đại (`.tp-upload-drop`). Bổ sung **Trợ lý gợi ý nhận xét học tập bằng AI** (`SessionCommentAdvisor`) ngay trên Sổ buổi học của cả 3 cổng đứng lớp (`POST /api/academic/attendance/sessions/:id/suggest-comment`, `POST /api/people/tutors/me/sessions/:id/suggest-comment`, `POST /api/people/assistants/sessions/:id/suggest-comment`): yêu cầu đã check-in, đúng học viên trong ca, hỗ trợ **ô nhập ý chính nhanh (`ghiChuGiaoVien`, nhấn `Enter` hoặc bấm nút)** để triển khai thành nhận xét chi tiết, 3 giọng văn (`Chuẩn mực`, `Khích lệ`, `Chi tiết`), nút **✨ Gợi ý cả lớp** cho lớp ≥ 2 học viên, tự phân tích xu hướng điểm 3 buổi gần nhất và gọi **Gemini Interactions API v1** (`gemini-4-hydrogen`, JSON Schema, `store: false`) khi có `GEMINI_API_KEY` — tự động chuyển mượt sang bộ gợi ý thông minh nội bộ nếu chưa cấu hình khóa hoặc API tạm gián đoạn. Bổ sung thanh trạng thái tiến độ trực tiếp trên Sổ buổi học và **hộp thoại giao diện web** cảnh báo rõ từng học viên chưa điểm danh / chưa nhận xét khi rời trang hoặc lưu sổ (thay hộp thoại mặc định trình duyệt). Worker email hỗ trợ bật tùy chọn vòng nền ngay trong container Railway qua biến `EMAIL_WORKER_ENABLED=true` và `EMAIL_WORKER_INTERVAL`, kèm màn hình theo dõi & kích hoạt **Hàng đợi Email** trực tiếp trên giao diện Admin (`GET/POST /api/communication/notifications/email-queue[/run]`, kiểm tra kết nối SMTP nhanh 2s, không lộ mật khẩu, ghi `audit_log`). |
| Vận hành thông minh & Tiện ích Demo | **Smart Alerts** (`GET /api/reporting/dashboard/alerts`) tự quét 4 nhóm cảnh báo trên Dashboard Admin & Giáo vụ kèm nút nhảy 1 chạm; **Xuất lịch `.ics`** chuẩn RFC 5545 (`TZID=Asia/Ho_Chi_Minh`, `VALARM -PT30M`) trên cổng Phụ huynh, Giáo viên, Gia sư, Trợ giảng; **In / Lưu PDF Phiếu báo kết quả học tập A4** cho Phụ huynh (gồm KPI, biểu đồ SVG tiến trình, phân bố chuyên cần, bảng nhận xét); **Thanh tìm nhanh `Ctrl+K`** (`GET /api/reporting/dashboard/quick-search`) cho Admin & Giáo vụ (hỗ trợ tiền tố `PH-`, tuân thủ phân quyền và che tuyệt đối lương/nhân sự ngoài Admin). |
| Tinh gọn giao diện & UX toàn hệ thống (6 vai trò + Landing/Login) | Lược bỏ văn bản thừa, thuật ngữ kỹ thuật (`EmailWorkerService`, `SKIP LOCKED`, tên bảng SQL ở kiểm toán) và khối nút trùng menu trên cả 6 cổng; tổ chức lại `Danh mục & Cấu hình` thành 3 tab, `Ứng tuyển` người dạy thành sub-tab đếm số, `Lịch rảnh` dạng lưới tuần cố định `Thứ 2 – CN`, bảng `Kiểm toán` Việt hóa kèm bảng diff dễ đọc. Sửa 10 lỗi UX thực tế: chuẩn hóa thang điểm mức tiếp thu `1–5` (`/5.0`) ở biểu đồ và phiếu in Phụ huynh, bỏ cắt `Nội dung CK` ở Đối soát, lọc cảnh báo `don_xin_nghi` khỏi Admin, không tự chọn sẵn khóa đầu ở form tư vấn trang chủ, nút `+N ca nữa` ở Lịch tháng nhảy thẳng sang Lịch tuần đúng ngày, khử lặp `"Trực tuyến Online"`/`"Tại nhà học viên"`, ẩn nút `Thanh toán QR` trùng khi đã gửi chờ đối soát, hiển thị rõ đối tượng trên hộp thoại duyệt nghỉ/chỉnh công, tách dòng `clamp-1` tránh cắt `Lịch rảnh`/`GV-TG`, chuẩn hóa hiển thị thẻ lịch tuần/cập nhật tên dropdown hồ sơ, ẩn `#heroPortalLink` cho khách và sửa menu ngăn kéo Mobile `375×812` cho cổng Phụ huynh & Giáo viên/Gia sư/Trợ giảng. |

| Phạm vi | Kết quả đã chạy trên môi trường cô lập |
| --- | --- |
| Cấu trúc và cú pháp | 3/3 hash, 6 module, 22 feature, 257 file PHP và 38 file JavaScript + inline script `index.html` đạt |
| PHP | 165 core + 910 tích hợp HTTP/MySQL + 554 quản trị = **1.629 kiểm tra đạt** |
| SQL | 11 integrity + 8 regressions + 20 attributes + 12 workflows + 27 business_rules + 20 operations_ready = **98 tình huống đạt**, `database/checks.sql` 0 vi phạm, `sp_demo_educenter` đạt |
| Vòng đời DB | Cài mới 008, nâng 003/004 lên 008, chạy lại migration, kiểm tra demo và khôi phục bản sao đạt |
| Trình duyệt E2E | Kiểm thử trực tiếp trên stack cô lập (`127.0.0.1:5056`) qua Landing, Login và đầy đủ **6 vai trò** (Admin, Giáo vụ, Giáo viên, Gia sư, Trợ giảng, Phụ huynh) ở cả Desktop (`1440×900`) và Mobile (`375×812`): đạt toàn bộ luồng nghiệp vụ, 5 tính năng mới, đợt tinh gọn giao diện/10 bản sửa UX + menu mobile và **Trợ lý gợi ý nhận xét AI** trên cả 3 cổng đứng lớp (đối chiếu hiển thị lưu sổ sang cổng Phụ huynh); **0 lỗi JS console**, **0 lỗi HTTP ≥ 400** ngoài probe khách `/api/auth/me` (`401`) |

**Giới hạn nghiệm thu.** Lượt duyệt menu chưa bao phủ mọi thao tác ghi dữ liệu. SePay và payOS được thử bằng dữ liệu mô phỏng. Chưa xác nhận giao dịch ngân hàng thật, SMTP và lịch worker production hoặc đăng nhập Google bằng tài khoản thật trong lượt này.

**Trước khi phát hành.** Đối chiếu thay đổi trong PR `develop → main`, kiểm tra cấu hình tự triển khai, xin xác nhận trước khi triển khai production. Sau đó kiểm tra phiên bản, sức khỏe API và năm luồng demo gồm tuyển sinh đến xếp lớp, hóa đơn đến đối soát, sổ buổi đến chấm công, đổi lịch và nghỉ cả lớp, nghỉ cá nhân đến học bù.

<a id="quy-tac-phoi-hop"></a>
### 10.1. Phân công 3 người và quy tắc phối hợp API

**Phân công đã chốt:** người 1 là chủ đồ án, giữ toàn bộ cổng Admin/Giáo vụ và quyết định nghiệp vụ; người 2 giữ đăng nhập, trang giới thiệu và cổng Phụ huynh; người 3 giữ cổng Giáo viên/Gia sư/Trợ giảng. Mỗi người làm BE/FE trong phạm vi được giao, tận dụng code đã có. Phân công này không thay quyền nghiệp vụ tại mục 2–4 và không có nghĩa các feature đã hoàn thành.

| Người | Phạm vi phát triển | Ranh giới khi phối hợp |
| --- | --- | --- |
| 1 — chủ đồ án | Quản trị tài khoản/quyền, danh mục/khóa, tuyển sinh/điều phối, lớp/ghi danh/lịch/bù, màn duyệt nghỉ/điều chỉnh công, hóa đơn/đối soát, đơn giá/chốt/trả/mở công, báo cáo; review và tích hợp chung | Admin mới xếp lớp, xác nhận thu và quản trị công/lương; Giáo vụ chỉ xử lý đúng quyền đã chốt. Giữ các API duyệt/chốt/xử lý, hợp đồng dữ liệu và thay đổi DB/server dùng chung. |
| 2 | Cơ chế đăng nhập/đăng xuất/đổi mật khẩu/phiên, khung FE và Ajax dùng chung, trang giới thiệu, hồ sơ/chọn con/đăng ký/nhu cầu/phản hồi, phụ huynh xem lịch/học vụ/tài liệu, gửi nghỉ, hóa đơn/khởi tạo thanh toán/lịch sử; thông báo web và worker email | Màn quản lý tài khoản/ma trận quyền thuộc người 1. Chỉ thao tác con thuộc phụ huynh xác thực; gửi yêu cầu hoặc tạo giao dịch không đồng nghĩa duyệt/đã thu. Mọi thay đổi quyền và cập nhật tài chính phải theo hợp đồng người 1 chốt. |
| 3 | Hồ sơ/chuyên môn/lịch rảnh của người dạy, phản hồi đề xuất, lịch/lớp được phân công, check-in/out/phút công, đề nghị điều chỉnh, nội dung buổi/điểm danh/điểm/tài liệu, gửi nghỉ và xem lịch bù | Chỉ truy cập ca/học viên được phân công; phân biệt quyền Giáo viên/Gia sư/Trợ giảng. Không trả đơn giá/tiền lương cho các cổng này; không tự duyệt công hoặc xếp lớp. |

#### Chốt hợp đồng API trước khi triển khai

Người 1 chốt trong tài liệu này trước khi các bên code/nối API: endpoint và HTTP method; người giữ feature/file; request/response và ý nghĩa ID; trường bắt buộc; trạng thái ban đầu, chuyển trạng thái và bên được chuyển; nhóm quyền kèm phạm vi dữ liệu; lỗi/xung đột; cách xử lý gửi lặp đối với thao tác tài chính hoặc thao tác cần chống trùng. Theo quy ước API tại mục 8 và tên trạng thái DB hiện hành; không tự tạo trạng thái chỉ để khớp nhãn demo.

API dùng chung do người 1 và đầu mối feature thống nhất; không tạo bản sao dữ liệu/service theo từng cổng. Thay đổi hợp đồng phải cập nhật đặc tả và báo người phụ thuộc trước khi tích hợp; nếu có thay đổi cài/chạy/kiểm thử thì cập nhật thêm hướng dẫn sử dụng. Nội dung tài liệu mới chỉ thêm vào hai file chính thức hiện có.

#### Người gửi yêu cầu và người duyệt/xử lý

Người 2/3 triển khai thao tác gửi, xem và theo dõi kết quả trong cổng của mình; người 1 triển khai thao tác xử lý của Admin/Giáo vụ. Ví dụ: người dạy gửi điều chỉnh công → Admin duyệt và áp dụng nhất quán; phụ huynh gửi đơn nghỉ → Giáo vụ xử lý; phụ huynh khởi tạo thanh toán → xác thực giao dịch và Admin đối soát/xác nhận theo luồng mục 4.3. Check-in/out và nhập học vụ là thao tác trực tiếp theo quyền, không tự thêm bước chờ duyệt ngoài nghiệp vụ đã chốt.

BE luôn kiểm tra tài khoản, quyền, scope và chuyển trạng thái; không tin vai trò/actor/giờ check-in/số tiền đã thu do FE gửi, không dùng ẩn nút thay cho kiểm tra quyền. Xếp lớp độc lập tiền đóng; dữ liệu lương chỉ Admin. Thao tác gửi yêu cầu không được tự cấp quyền duyệt hoặc làm thay đổi kết quả tài chính.

#### Người giữ file, PR và điều kiện bàn giao

- Trước task, ghi đầu mối feature và file dùng chung trong mô tả task/PR. Người 1 giữ phần xử lý Admin/Giáo vụ; người 2 giữ cơ chế đăng nhập và khung FE dùng chung; người 3 giữ cổng người dạy. Feature giao nhau phải chỉ định một người giữ route/service chính để ghép phần gửi và phần duyệt; trao đổi trước khi sửa cùng file, không nhân đôi feature hoặc thêm backend Node.
- GitHub chỉ giữ **develop** và **main** theo quyết định ngày 11/11/2026: thành viên cùng phát triển/push vào develop; main giữ bản ổn định, chỉ nhận PR develop → main sau khi người 1 kiểm thử, thấy demo đạt và duyệt merge. Không push thẳng main, force-push hai nhánh hoặc tạo nhánh remote mới. CI chạy cho push develop/main và PR vào hai nhánh này; quy tắc nhóm không tự đồng nghĩa GitHub đã bật bảo vệ nhánh.
- Chia commit nhỏ theo luồng trên develop; cập nhật trước khi làm, thống nhất file dùng chung, commit và đồng bộ lại trước khi push. Khi có xung đột, giải quyết và kiểm thử lại, không ghi đè lịch sử đồng đội. Người 1 ưu tiên merge commit khi duyệt PR và đồng bộ main về develop trước đợt tiếp theo; không reset/force-push để ép hai nhánh giống nhau. Cách thao tác ở mục 8 của hướng dẫn sử dụng.
- PR develop → main ghi API/quyền đã đổi, phụ thuộc, hướng kiểm tra, kết quả thực chạy và phần chưa làm. Không tự đổi nghiệp vụ/DB/schema trong thay đổi giao diện. Thay đổi DB cần người 1 thống nhất, migration và quy trình an toàn tại mục 7.
- Mỗi người tự kiểm thử luồng đúng, dữ liệu sai, sai quyền và truy cập chéo đối tượng; phần gửi/duyệt phải thử cả hai phía. Đặc biệt kiểm tra phụ huynh đổi id con, người dạy đổi id ca, vai trò khác đọc lương/xếp lớp, gửi lặp và các trạng thái bị khóa. Integration/SQL chỉ chạy DB riêng tên kết thúc `_test`; PHP integration thêm `TEST_WITH_DB=1`.
- Người 1 review và kiểm thử luồng xuyên suốt liên quan trước khi merge: đăng ký → phát hành hóa đơn/thanh toán/đối soát; xếp lớp độc lập thanh toán → lịch → check-in/học vụ/checkout → chốt công; gửi nghỉ/điều chỉnh → xử lý theo quyền. Không có bước hoàn thiện nào cho phép bỏ qua kiểm tra bắt buộc hoặc commit secret/backup.
- Chỉ đánh dấu hoàn thành khi phần được giao gọi API PHP thật, lưu/đọc MySQL đúng, quyền được kiểm tra ở BE và có kết quả kiểm thử. Demo/localStorage, DB hoặc khung file riêng lẻ chưa chứng minh luồng đã chạy; phần chưa triển khai giữ TODO/status planned.

Checklist thao tác dành cho đồng đội nằm ở [mục 8.3 của hướng dẫn sử dụng](huong-dan-cai-dat-va-su-dung.md#phoi-hop-nhom).

<a id="cai-thien-backlog"></a>
### 10.2. Danh sách hạng mục cải thiện đã hoàn thiện (Ưu tiên 2 — ngày 20/12/2026)

Toàn bộ các hạng mục cải thiện sản phẩm đã được triển khai tương thích ngược trên schema `008_security_perf` (không cần migration mới):

- **Đã có — Lọc khóa học theo môn học trên trang chủ công khai (`frontend/index.html` + `ParentsRepository::publicLanding()`):** biến dãy nút môn học thành bộ lọc tương tác (`Tất cả` + số lượng từng môn, ánh xạ qua `lop_hoc.mon_hoc_id` kèm fallback chuẩn hóa tên môn), giữ nguyên carousel ngang, tự reset vị trí trượt và cung cấp trạng thái trống kèm nút tư vấn môn đó.
- **Đã có — Sửa nét trang trí thừa ở tiêu đề có nút trượt (`frontend/index.html`):** đổi selector sang `.l-sec-head > div:first-child::before` để thanh nhấn xanh chỉ hiển thị trên cột tiêu đề.
- **Đã có — Admin duyệt hiển thị công khai hồ sơ giảng dạy (`StaffRepository::setPublicVisibility()`, `staff.js`):** lưu danh sách ẩn qua `cau_hinh.public_hidden_teacher_ids`, cung cấp endpoint `PUT /api/administration/staff/{id}/public-visibility` (chỉ Admin) và nút chuyển nhanh `Ẩn web` / `Duyệt web` trên bảng Nhân sự.
- **Đã có — Cấu hình hotline & email chung trung tâm (`CatalogRepository`, `CatalogValidator`, `catalog.js`, `index.html`):** cho phép Admin cấu hình hai khóa `hotline_trung_tam` và `email_trung_tam` trong màn Cấu hình hệ thống và tự động hiển thị trên trang chủ.
- **Đã có — Biểu đồ tiến trình học tập Phụ huynh (`parents.html`, `parents.js`, `parents.css`):** biểu đồ SVG điểm bài tập theo buổi, đường mức độ tiếp thu quy đổi, 4 thẻ KPI tổng hợp và thanh phân bố 4 trạng thái chuyên cần.
- **Đã có — Gợi ý ghép giáo viên/gia sư theo độ phù hợp (`AdmissionsRepository`, `AdmissionsService`, `admissions.js`):** chấm điểm 0–100 dựa trên chuyên môn/khối lớp, khu vực/hình thức, vai trò phù hợp loại lớp, kinh nghiệm, tải lịch 14 ngày tới và ngân sách; tự xếp hạng giảm dần kèm nhãn lý do.
- **Đã có — Tự động cập nhật trạng thái thanh toán QR (`parents.js`):** tối ưu polling theo `visibilitychange` (tạm dừng khi ẩn tab, kiểm tra lại ngay khi quay lại tab, giãn chu kỳ nhẹ sau 2 phút) cho SePay/payOS và bổ sung tự động kiểm tra trạng thái cho hóa đơn VietQR đang chờ Admin đối soát.
- **Đã có — Tùy chọn chạy Email Worker trên Railway (`backend/scripts/docker-entrypoint.sh`, `config/deploy.env.example`):** hỗ trợ bật vòng lặp nền `php spark educenter:email-worker` chạy dưới quyền `www-data` bằng biến môi trường `EMAIL_WORKER_ENABLED=true` và `EMAIL_WORKER_INTERVAL` (mặc định `300` giây, tối thiểu `30` giây).
- **Đã có — Bảng Cảnh báo vận hành thông minh (Smart Alerts) (`DashboardRepository::smartAlerts()`, `dashboard.js`, `academic-affairs.js`):** tự động quét dữ liệu thật theo 4 nhóm (học viên tụt phong độ/vắng nhiều, ca 48h chưa đủ phân công/đang tuyển ca, hóa đơn quá hạn/sắp đến hạn 3 ngày, quên check-out >30 phút & đơn chờ duyệt) ngay trên Dashboard Admin và Giáo vụ, có bộ lọc nhóm và nút nhảy 1 chạm tới đúng màn hình xử lý.
- **Đã có — Theo dõi & Chạy Hàng đợi Email trên giao diện Admin (`EmailWorkerService::queueOverview()`, `NotificationsService::runEmailQueue()`, `catalog.js`):** xem số liệu Chờ gửi / Đã gửi / Thử lại / Thất bại, trạng thái SMTP (không lộ mật khẩu), xem trước nội dung email và bấm **Chạy gửi email ngay** (chỉ Admin, kiểm tra kết nối SMTP nhanh 2 giây, ghi dấu vết `chay_email_worker_ui` vào `audit_log`).
- **Đã có — Xuất lịch học / lịch dạy ra tệp `.ics` chuẩn RFC 5545 (`helpers.js`, `parents.js`, `teaching-portal.js`):** đồng bộ trực tiếp vào Google Calendar, Apple Calendar, Outlook với múi giờ `Asia/Ho_Chi_Minh (+07:00)` và nhắc lịch tự động trước 30 phút (`VALARM -PT30M`).
- **Đã có — In / Lưu PDF Phiếu báo kết quả học tập A4 cho Phụ huynh (`parents.html`, `parents.js`, `parents.css`):** xuất phiếu báo kết quả tổng hợp gồm thông tin học viên, 4 chỉ số KPI, biểu đồ SVG tiến trình điểm, phân bố chuyên cần, bảng nhận xét từng buổi và phần ký xác nhận.
- **Đã có — Thanh tìm nhanh toàn cục `Ctrl + K` (Command Palette) cho Admin & Giáo vụ (`DashboardRepository::quickSearch()`, `administration.php`, `administration.module.js`):** tìm tức thì màn hình chức năng, Học viên, Phụ huynh (hỗ trợ cả tiền tố `PH-`), Lớp học, Hóa đơn và Nhân sự (chỉ Admin, tuyệt đối không lộ đơn giá/lương), điều hướng bàn phím `↑`/`↓`/`Enter`/`Esc` và tự điền bộ lọc khi chuyển trang.

<a id="lich-su"></a>
## 11. Lịch sử và tài liệu nguồn

| Mốc | Thay đổi được giữ trong thiết kế |
| --- | --- |
| SQL gốc | 35 bảng, bản tham khảo có lệnh xóa DB, không dùng triển khai |
| 001_feature_based | Tách schema/seed/routine/trigger, thêm schema_migrations, khóa/ràng buộc và công cụ cài an toàn |
| 002_routine_review | Sửa helper/khóa/thu tiền/chốt công,8 hồi quy; không ALTER dữ liệu nghiệp vụ |
| 003_attribute_review | Bỏ học viên dư ở chi tiết hóa đơn, da_doc tự tính, tách lý do từ chối, metadata/phản hồi/timestamp,51 SQL cases |
| 004_business_rules | Thêm5 bảng khóa/đăng ký/giá giờ/nghỉ lớp/bù cá nhân,41 bảng; phút công giao lịch, Admin lương, thu trọn khóa |
| 005_operations_ready | Thêm intent/event thanh toán,43 bảng; thông báo, dấu vết xếp lớp, check-in đơn giản không giới hạn |
| 006_shift_recruitment | Thêm đề xuất tuyển ca và ứng tuyển ca, tổng 45 bảng |
| 007_email_queue_index | Thêm chỉ mục hàng đợi gửi email trên thong_bao |
| 008_security_perf | Phiên và thu hồi token, metadata giao dịch, chỉ mục hóa đơn, thanh toán và audit |
| PHP migration | Thay Node/Express bằng CodeIgniter 4, giữ bcrypt/DB, auth/API/portal/CI; PR #5 |
| Quản trị API | Catalog/Permissions, version ma trận/audit, PR #6 |
| DB 004 và DB/server005 | PR #7 và PR #8 đã merge; hai file tài liệu hiện hành thay nhóm Markdown rời cũ |

Rà soát003 ngày 03/11 dùng MySQL 8.4.13 riêng,51/51 ca và nâng từ gốc/001/002, bảo toàn dữ liệu. Các con số15 hash/18 feature/198 khung ở báo cáo cũ chỉ là cấu trúc lúc đó, không phải repo hiện nay. Các mục “chưa rõ GPS/phí bù/quyền chốt/nhà có nhiều phụ huynh” đã được xác nhận như mục 3; không đưa trở lại danh sách chờ chốt. Không tự gán đủ BR01–BR20 vì Word/Markdown cũ dùng mã khác nhau; dùng tên nghiệp vụ hiện hành.

Nguồn giữ nguyên byte:

- [Word nghiệp vụ gốc](../reference/quy_trinh_nghiep_vu_v2.docx): chỉ tham khảo lịch sử khi khác quyết định mới.
- [SQL gốc](../reference/database/schema-original.sql): không chạy vào DB hiện có.
- [Giao diện gốc](demo/index.html) dùng tham khảo bố cục và tính năng đã chốt.
- [Manifest hash](../reference/preserved-files.json): kiểm tra bảo toàn3 nguồn trên.

Đề cương IS207 PDF là file chủ đồ án cung cấp trong cuộc trao đổi, không được tự thêm bản vào repo. Mật khẩu web/DB/JWT, file env cá nhân, backup và tài khoản merchant không nằm trong hai tài liệu hoặc lịch sử code được chủ động bổ sung.

<a id="api-quan-tri"></a>
## 12. Chi tiết API quản trị hiện có

Các route cần `Authorization: Bearer <token>`. Response dùng `{success:true,data:...}`; lỗi có `code` và `message`. Mô tả API hiện có trên nền PHP/CodeIgniter và schema 008.

### Hồ sơ và mật khẩu cá nhân

Ngày 19/11/2026, hộp thoại hồ sơ dùng `margin:auto` cùng bố cục dùng chung cho mọi vai trò. Giáo viên hiển thị chuyên môn và lịch rảnh bằng phần mở rộng trong cùng thành phần hồ sơ, giữ thao tác tuần/tháng và CRUD lịch rảnh.

### QR ngân hàng và tài khoản nhận học phí

Ngày 19/11/2026 tích hợp commit QR/đăng ký khóa từ develop và sửa luồng xác nhận. Xóa QR giả dự phòng, số tài khoản viết cứng, tùy chọn cổng chưa tích hợp và nhánh để Phụ huynh tự mượn quyền Admin xác nhận tiền. Trang công khai đăng ký xong chuyển đến hóa đơn trong cổng Phụ huynh để dùng một luồng thanh toán.

- `GET/POST /api/finance/tuition/bank-accounts`, `PUT /:id`, `POST /:id/default` chỉ Admin. Dữ liệu lưu trong `cau_hinh` namespace `payment.bank.*` trên schema 008, có audit và khóa giao dịch. Một khóa mặc định duy nhất; không ngừng dùng tài khoản mặc định trước khi chọn tài khoản khác. Không cần DDL mới.
- `GET /api/people/parents/invoices/:id/payment-qr` kiểm tra sở hữu hóa đơn, trạng thái phát hành và số dư. Payload NAPAS gồm BIN, số tài khoản, VND, số dư và nội dung `EDUHD<id>`, CRC-16/CCITT-FALSE. Ảnh SVG tạo offline bằng [Endroid QR Code](https://github.com/endroid/qr-code), không gửi thông tin tài khoản sang dịch vụ ảnh QR ngoài. Đối chiếu payload với [vector của thư viện VietQR](https://github.com/xuannghia/vietnam-qr-pay).
- Phiếu QR có chữ ký HMAC để ràng buộc phụ huynh, hóa đơn, số tiền và tài khoản nhận. `POST /api/people/parents/payments` chỉ nhận kênh VIETQR_NAPAS, số tiền đúng và paymentToken hợp lệ. Thông tin nhận tiền lúc mở QR được lưu trong audit của giao dịch để đối soát nếu tài khoản mặc định thay đổi. Gửi lặp trả cùng thông báo đang chờ; Phụ huynh không thể tự xác nhận thu.
- Khi đối soát thủ công, Admin đối chiếu ngân hàng và dùng API xác nhận hiện có để lập phiếu thu, cập nhật công nợ/thông báo. QR không tự chứng minh tài khoản thật thuộc Trung tâm; Admin phải xác minh người nhận trước khi dùng. Tài khoản DEMO có nhãn rõ và không sinh QR chuyển tiền.

#### Tải QR và đối soát payOS (19/11/2026)

- Admin tải PNG/JPG tại `POST /api/finance/tuition/qr-images`. BE kiểm tra định dạng/kích thước, đọc VietQR NAPAS, xác minh CRC/currency/tài khoản, chuẩn hóa PNG và lưu ngoài public. Ảnh tham chiếu bằng SHA256 tại `payment.qr.<id>`, không lưu blob trong `cau_hinh.gia_tri`. Sửa tài khoản không khớp ảnh bị từ chối. `GET /bank-accounts/:id/qr-image` chỉ Admin; ảnh gốc không được dùng làm bằng chứng giao dịch.
- `POST /api/people/parents/invoices/:id/checkout` chỉ nhận hóa đơn thuộc phụ huynh đang đăng nhập, lấy số dư từ DB, dành một orderCode ổn định và gọi SDK payOS chính thức. QR trả về phải khớp ngân hàng/tài khoản mặc định, VND, số tiền và mã nội dung. Mã động theo hóa đơn là mã thanh toán chính; ảnh tĩnh được quản lý để lựa chọn tài khoản. Không thể ép số tiền hóa đơn vào một ảnh QR tĩnh có sẵn.
- Admin có thể hủy yêu cầu chưa nhận tiền qua `POST /transactions/:id/cancel-payos` sau khi payOS xác minh hủy và số tiền nhận bằng 0; yêu cầu đã nhận tiền không được hủy bằng luồng này. Cùng hóa đơn đang chờ dùng lại một intent; snapshot tài khoản không đổi khi Admin thay QR mặc định. Các API ngoài mạng chạy ngoài transaction DB, có timeout và không đổi orderCode sau lỗi. Khi tạo link thất bại hoặc kết quả không khớp, không tạo QR thanh toán dự phòng khác hoặc tự ghi nhận thu; cần kiểm tra lại/kênh payOS.
- Webhook `POST /api/finance/tuition/payos/webhook` xác minh chữ ký HMAC bằng SDK rồi gọi lại API payOS có xác minh chữ ký phản hồi. Kiểm tra orderCode/paymentLinkId, trạng thái PAID, số tiền nhận đúng đủ, VND, số tài khoản, nội dung và reference ngân hàng. Chỉ tự xác nhận một giao dịch khớp toàn bộ số dư. Khoản thiếu/thừa, nhiều lần chuyển hoặc không khớp chuyển sang chờ đối soát; không tự gộp hoặc hoàn tiền.
- Trên DB 008, khóa Admin hiện hành → hóa đơn → intent → event; dedupe reference toàn cổng. Event + phiếu thu + intent thành công + audit nằm trong một transaction. Trigger hiện hành cập nhật công nợ và thông báo. Gửi lại webhook, kiểm tra lại từ giao diện và chạy đồng thời không sinh thêm phiếu thu; hóa đơn đã được thu qua kênh khác không bị thu chồng. Không thay DDL, không sửa chứng từ đã kết thúc.
- Phụ huynh dùng `GET /invoices/:id/payment-status` để xem DB và `POST /invoices/:id/check-payment` để yêu cầu BE đọc lại payOS. Đổi URL quay về, gửi ảnh hay bấm nút không xác nhận thanh toán. Admin dùng `POST /transactions/:id/check-payos`; route xác nhận thủ công cũ từ chối intent PAYOS, tránh vô tình bỏ qua kiểm chứng.
- Admin xem kết nối qua `GET /api/finance/tuition/payos/status`, đăng ký/xác minh webhook bằng `POST /payos/connect`. Client ID/API Key/Checksum Key chỉ nằm env riêng; frontend chỉ nhận trạng thái và trường cấu hình còn thiếu. Cấu hình đổi phải xác minh webhook lại. `PAYOS_RECONCILE_USER_ID` chỉ định Admin đang hoạt động chịu trách nhiệm phiếu thu, audit phân biệt `signed_webhook_and_api`/`signed_api` với thao tác thủ công.
- **Chưa kích hoạt tiền thật:** repo có mã tích hợp và kiểm thử giả lập có chữ ký, chưa được cung cấp credentials kênh payOS, tên miền/webhook công khai hoặc nghiệm thu khoản thật. Gia sư/Trợ giảng vẫn giữ tiến độ planned của cổng nghiệp vụ; thay đổi này không biến các cổng đó thành hoàn tất.

Quy trình: **Chọn QR mặc định → Mở hóa đơn → Tạo intent/QR payOS → Chờ chuyển khoản → Kiểm chứng webhook và API → Lập phiếu thu/cập nhật Đã thanh toán**. Nhánh không khớp giữ công nợ và hiển thị lý do cho Admin kiểm tra.

Nguồn giao thức: [SDK PHP payOS](https://payos.vn/docs/sdks/back-end/php/), [API payOS](https://payos.vn/docs/api/), [chữ ký webhook](https://payos.vn/docs/tich-hop-webhook/kiem-tra-du-lieu-voi-signature/). Cách cấu hình cụ thể nằm tại mục 11.1 của hướng dẫn cài đặt.

### Chi tiết hồ sơ cá nhân

Ngày 18/11/2026, menu tài khoản của Giáo vụ, Giáo viên, Gia sư, Trợ giảng, Phụ huynh có xem/sửa hồ sơ, đổi mật khẩu và đăng xuất. Admin sử dụng cùng biểu mẫu hồ sơ cơ bản và đổi mật khẩu. Gia sư/Trợ giảng mới có phần tài khoản và hồ sơ, cổng nghiệp vụ riêng vẫn planned.

`GET /api/auth/me/profile` trả thông tin cá nhân theo user từ phiên đăng nhập, kèm thông tin công tác cho Giáo vụ, chuyên môn cho ba vai trò người dạy, các con thuộc phụ huynh cho Phụ huynh. Response không chứa mật khẩu, đơn giá, lương hoặc tài khoản ngân hàng. `PUT` cùng route chỉ nhận trường cá nhân được phép theo vai trò. Mọi trường userId/role/quyền/cơ sở/trạng thái/đơn giá bị từ chối. Người dạy dùng lại luồng cập nhật hồ sơ có audit. Quyền này không mở rộng check-in/out hoặc nghiệp vụ vốn chỉ dành cho Giáo viên.

`PUT /api/auth/change-password` kiểm tra mật khẩu hiện tại dưới khóa account, giữ nguyên byte mật khẩu và xác nhận mật khẩu nếu được gửi. FE luôn gửi đủ ba trường, kiểm tra ngay độ dài 6–72 byte và xác nhận khớp. Đổi thành công xóa cookie phiên và bắt đăng nhập lại. Các JWT cũ hết hiệu lực qua fingerprint mật khẩu. Hai route hồ sơ cũng có alias `/api/administration/auth/me/profile`. Bộ kiểm thử HTTP/MySQL kiểm tra đủ vai trò trên CSDL `_test`, quyền sở hữu hồ sơ, trường bị cấm, trùng email, dữ liệu cá nhân không hợp lệ, mật khẩu sai, xác nhận không khớp và thu hồi phiên cũ.

### Danh mục quản trị

Prefix: `/api/administration/catalog`.

| Route | Ý nghĩa | Quyền |
| --- | --- | --- |
| GET prefix | Đọc bốn danh mục, chỉ mục active cho form chọn | Quyền xem lớp/vận hành |
| GET /subjects, /grade-levels, /regions, /campuses | Danh sách; `q` tìm kiếm, `isActive=0` hoặc `1` để lọc (trừ cấp lớp) | Quyền xem lớp/vận hành |
| GET /resource/:id | Chi tiết, gồm cả mục đã ngừng dùng | Quyền xem lớp/vận hành |
| POST /subjects, /regions, /campuses | Tạo mục mới, HTTP 201 | Admin |
| PUT /resource/:id | Cập nhật một phần trường | Admin |
| DELETE /subjects/:id, /regions/:id, /campuses/:id | Ngừng sử dụng: isActive=false, giữ liên kết/dữ liệu | Admin |
| GET /settings | Danh sách cấu hình nghiệp vụ | Admin |
| PUT /settings/:key | Sửa giá trị cấu hình được hỗ trợ | Admin |

`resource` chỉ nhận subjects, grade-levels, regions, campuses. Môn dùng `ma`, `ten`, `isActive`; khu vực dùng `ten`, `thanhPho`, `isActive`; cơ sở dùng `maCoSo`, `tenCoSo`, `diaChi`, `soDienThoai`, `email`, `khuVucId`, `quanLyId`, `isActive`. `id` và `createdAt` không sửa qua request. Boolean JSON nhận true/false hoặc số 0/1, không nhận chuỗi "false".

Ví dụ tạo môn:

```json
{"ma":"TIN","ten":"Tin học","isActive":true}
```

Tạo cơ sở bắt buộc mã/tên/địa chỉ. Khu vực nếu gán phải đang active. Quản lý nếu gán phải có hồ sơ nhân viên đang làm hoặc tài khoản Admin active. Các trường tùy chọn như email, khuVucId, quanLyId có thể truyền null để xóa liên kết; không truyền thì giữ nguyên khi PUT.

Cấp lớp giữ ID/cấp học chuẩn 1–12 vì thuật toán chuyên môn dùng khoảng cấp lớp. Chỉ PUT `{"ten":"Lớp Chín"}` để đổi tên hiển thị. POST/DELETE cấp lớp trả 405. Danh mục ngừng dùng không xuất hiện trong bootstrap, nhưng không tự hủy lớp/hợp đồng đang tham chiếu.

Settings hỗ trợ:

- checkin_truoc_phut, checkout_sau_phut giữ giá trị -1 theo chính sách không giới hạn sớm/muộn đã chốt; API chỉ nhận lại đúng giá trị này.
- checkin_tre_sau_phut giữ giá trị 0, vào sau giờ lịch được đánh dấu trễ.
- checkin_minh_chung: chỉ nhận chuỗi khong theo nghiệp vụ hiện hành, không GPS/ảnh.
- han_nhap_bao_cao_gio: số nguyên 1–8760 giờ.

Ví dụ sửa hạn nhập báo cáo dùng PUT `/settings/han_nhap_bao_cao_gio` với `{"giaTri":30}`. Không dùng API này để ghi JWT_SECRET, mật khẩu DB hoặc biến môi trường. Khóa cấu hình ngoài danh sách trả 404. Mọi thay đổi danh mục/cấu hình ghi audit trong cùng transaction.

### Phân quyền

Prefix: `/api/administration/permissions`. Toàn bộ route chỉ dành cho Admin.

| Route | Ý nghĩa |
| --- | --- |
| GET /groups | 5 nhóm quyền chuẩn và số tài khoản |
| GET /functions | Chức năng active trong DB |
| GET /groups/:id/permissions | Ma trận đầy đủ, quyền thiếu được xem là false, kèm version |
| PUT /groups/:id/permissions | Thay ma trận, yêu cầu version hiện tại và đủ từng chức năng |
| PUT /groups/:id | Sửa description; không đổi tên/ID nhóm |
| GET /accounts | Tìm tài khoản theo q/groupId/status; phân trang page, perPage (1–100, mặc định 25) |
| PUT /accounts/:id/group | Gán nhóm: `{"groupId":2}` |

GET ma trận trả `data.group`, `data.permissions`, `data.version`. Mỗi dòng gồm functionId, functionName và 5 cờ view/add/edit/delete/download. Khi PUT, bỏ functionName và gửi đủ các dòng đang active:

```json
{
  "version":"<64 ký tự hex từ GET mới nhất>",
  "permissions":[
    {"functionId":1,"view":false,"add":false,"edit":false,"delete":false,"download":false}
  ]
}
```

Ví dụ trên chỉ minh họa một dòng; request thực phải chứa đủ chức năng từ GET. Thiếu/trùng chức năng hoặc bật add/edit/delete/download khi view=false trả 400. Nếu version cũ, trả 409 `PERMISSIONS_VERSION_CONFLICT`; frontend phải tải lại rồi để người dùng xem và lưu lại. Nhóm Admin luôn toàn quyền, sửa ma trận Admin trả 400 `ADMIN_PERMISSIONS_FIXED`.

API giữ 5 nhóm Admin, NhanVien, GiangVien, TroGiang, PhuHuynh; chưa có chức năng tạo nhóm tùy ý. GiangVien tách vai trò Giáo viên/Gia sư theo phân loại chuyên môn. Muốn gán NhanVien phải có hồ sơ nhân viên đang làm; GiangVien/TroGiang phải có hồ sơ chuyên môn phù hợp đang hoạt động. Bản local 11/11 có API Staff tạo hồ sơ nhân viên/chuyên môn cùng tài khoản trong một transaction, chi tiết tại mục 12.1.

Không tự đổi nhóm của chính mình. Các thay đổi nhóm Admin được tuần tự hóa và kiểm tra lại quyền người thao tác trong transaction, tránh hai admin đồng thời hạ quyền nhau làm mất toàn bộ quản trị. Danh sách tài khoản không trả password_hash. Bổ sung tạo/cập nhật/đặt lại mật khẩu tài khoản tại bản local 11/11 được mô tả ở mục 12.1. Ma trận nhóm ngoài Admin không nhận quyền ChamCongLuong.

<a id="quan-tri-admin"></a>
### 12.1. Bổ sung cổng quản trị ngày 11/11/2026

Đăng nhập tại `/login` rồi vào `/app`. Backend kiểm tra quyền và phạm vi dữ liệu cho từng yêu cầu. Các đường dẫn cổng cũ chỉ dùng để chuyển hướng.

| API | Thao tác và ràng buộc |
| --- | --- |
| GET `/api/reporting/dashboard?month=YYYY-MM` | Đếm học viên đang học, khóa đang mở, lớp đang học, công nợ hóa đơn đã phát hành; thực thu 4 tháng và số việc chờ, nhật ký gần đây. Chỉ Admin. |
| GET/POST `/api/administration/catalog/courses` | Tra cứu theo q/isActive và tạo khóa bằng ma, ten, moTa, hocPhi, isActive. Học phí VND nguyên không âm, tối đa 999999999999 theo cột DECIMAL(12,0). |
| GET/PUT/DELETE `/api/administration/catalog/courses/:id` | Xem/sửa/ngừng nhận đăng ký. Giá hiện hành ở khoa_hoc; giữ snapshot của đăng ký/hóa đơn và lịch sử tham chiếu. |
| GET `/api/administration/permissions/account-candidates?q=...` | Tìm tối đa 100 hồ sơ chưa có account để cấp tài khoản. Tìm theo tên/email. |
| POST `/api/administration/permissions/accounts` | Tạo account từ userId, groupId, username, password, status; status mặc định active. Giữ quan hệ một account/người và kiểm tra hồ sơ theo nhóm. |
| PUT `/api/administration/permissions/accounts/:id` | Sửa username/status active/locked/pending. Chặn tự khóa hoặc đưa chính mình sang pending; ghi audit trong cùng transaction. |
| PUT `/api/administration/permissions/accounts/:id/group` | Dùng luồng đổi nhóm đã có, kiểm tra lại Admin trong transaction và hồ sơ tương ứng. |
| PUT `/api/administration/permissions/accounts/:id/password` | Đặt mật khẩu bằng trường password, bcrypt theo chính sách hiện có; ghi sự kiện đặt lại, phiên cũ mất hiệu lực. |
| GET `/api/administration/audit` | Lọc q, bang, userId, hanhDong, tuNgay/denNgay, page/perPage; tối đa 100 mục/trang, sắp id giảm dần. |
| GET `/api/administration/audit/:id` | Chi tiết actor, thao tác, đối tượng, IP, thời điểm, dữ liệu trước/sau; che trường mật khẩu/token/secret/authorization kể cả bên trong JSON lồng nhau. |
| GET/POST `/api/administration/staff` | Danh sách/tạo nhân sự, users + account + hồ sơ nhân viên/chuyên môn và đơn giá ban đầu, ghi audit trong transaction. |
| GET/PUT `/api/administration/staff/:userId/profile` | Đọc/sửa liên hệ, ngân hàng, môn/khối, khu vực và lịch rảnh; thay đơn giá qua API riêng. |
| GET/POST `/api/administration/catalog/rooms` | Nhãn phòng học. Lưu khóa cấu hình `phong_hoc.<hash>` và hợp nhất nhãn lớp/buổi cũ. |
| GET `/api/academic/classes/registrations` | Danh sách đăng ký, giá snapshot, tình trạng thu và lớp đã xếp. |
| POST `/api/academic/classes/registrations/:id/assign` | Nhận lopId, kiểm đúng khóa/trạng thái/sĩ số, lưu xepBoi/xepLuc, độc lập thanh toán, gọi lại giữ cùng ghi danh. |
| GET `/api/finance/tuition/transactions` | Danh sách giao dịch đối soát cùng hóa đơn/phụ huynh/học viên, nguồn sự kiện và người xác nhận. |
| POST `/api/finance/tuition/transactions/:id/confirm` | Gọi sp_xac_nhan_giao_dich, lập phiếu một lần và cập nhật công nợ/thông báo. |
| GET `/api/finance/payroll?month=YYYY-MM` | Bảng công tạm tính/đã chốt/đã trả cùng lịch sử đơn giá. |
| POST `/api/finance/payroll/close` | Nhận userId, month; gọi sp_chot_cong và kiểm công/đơn chờ. |
| POST `/api/finance/payroll/:id/pay` | Ghi nhận chi trả một lần từ kỳ đã chốt, maGiaoDich tùy chọn. |
| POST `/api/finance/payroll/:id/unlock` | Nhận lyDo, gọi sp_mo_khoa_cong; kỳ đã trả được bảo vệ. |
| PUT `/api/finance/payroll/rates/:nhanSuId` | Nhận donGiaGio, gọi sp_dat_don_gia_gio, giữ giá ca đã bắt đầu. |
| GET `/api/finance/payroll/:userId/sessions?month=YYYY-MM` | Chi tiết công, phút giao lịch và giá snapshot để in phiếu. |
| GET `/api/academic/leave-requests/classes` | Yêu cầu nghỉ cả lớp và kết quả xử lý. |
| POST `/api/academic/leave-requests/classes/:id/decision` | Nhận trangThai da_duyet/tu_choi và ghiChu, duyệt hủy buổi theo trigger, xử lý lặp nhất quán. |
| GET `/api/finance/timekeeping/corrections` | Yêu cầu chỉnh giờ/công và phút đề xuất. |
| POST `/api/finance/timekeeping/corrections/:id/decision` | Duyệt/từ chối, kiểm giờ cũ và kỳ khóa, áp giờ/trạng thái/audit nguyên tử. |
| POST `/api/academic/scheduling/admin-sessions` | Lưu buổi và phân công, lặp 1–24 tuần, loại thường/bù, nguồn buổi gốc và học viên bù. |
| PUT `/api/academic/scheduling/admin-sessions/:id` | Sửa buổi chưa dạy/check-in, giữ nhiều trợ giảng và học viên bù hiện hữu, cập nhật snapshot lịch/phân công và audit. |

10 màn giữ theo bản Admin đã chốt gồm Tổng quan, Khóa học & Xếp lớp, Đối soát Thanh toán Web, Công/Đơn giá/Lương, Duyệt Nghỉ lớp/Công/Mở khóa, Nhân sự/Hồ sơ, Phân quyền, Danh mục/Cấu hình, Kiểm toán và Lịch toàn chuỗi. Quản lý tài khoản mở từ Nhân sự hoặc menu tài khoản. Lịch có tuần/tháng, bộ lọc, chi tiết, chỉnh/hủy buổi và xếp bù theo thỏa thuận.

Các card quyền lấy đúng 8 function hiện có trong DB gồm QuanLyTaiKhoan, QuanLyNhanSu, TiepNhanYeuCau, QuanLyLopHoc, VanHanhBuoiHoc, ChamCongLuong, HocPhiThanhToan và BaoCaoThongKe. Nhãn tổng quát system_admin/catalog_management/... trong dữ liệu mẫu prototype được thay bằng tên quyền thực tương ứng trên màn chạy thật. Các nhóm ngoài Admin giữ ràng buộc riêng cho lương.

API dùng camelCase. Dữ liệu audit giữ tên cột gốc và che thông tin nhạy cảm. Danh mục phòng dùng khóa `phong_hoc.<hash>` trong `cau_hinh`. Khi tạo hoặc sửa ca tại nhà, gửi `isOnline=false`, `coSoId=null` và `phongHoc=null`. Backend lưu nhãn Tại nhà học viên và từ chối tên phòng cơ sở với HTTP 400.

Khóa/mở tài khoản và đổi nhóm được tuần tự hóa qua khóa nhóm Admin, quyền người thao tác được kiểm tra lại trước khi ghi. Thay đổi trạng thái account ghi mốc phiên trong audit; JWT cũ không có hiệu lực trở lại sau khi mở khóa. Password/hash/token gốc không được trả qua API quản trị hoặc đưa vào audit mới. Thao tác tạo/sửa tài khoản, khóa học, danh mục/cấu hình và ma trận quyền ghi nhật ký trong transaction.

Dashboard dùng ngày thanh toán theo giờ DB +07 để cộng phiếu thu hợp lệ và trừ phiếu hoàn hợp lệ. Hóa đơn nháp/hủy bị loại khỏi công nợ; thống kê khóa/lớp/học viên và việc chờ phản ánh dữ liệu hiện tại. Bốn tháng không có phiếu được điền 0; tháng lọc tác động phần thực thu. Các nút công việc chờ dẫn tới màn đối soát, xếp lớp và phê duyệt tương ứng.

FE lấy trực tiếp HTML/CSS từ 10 màn Admin của `docs/demo/index.html` bằng `backend/scripts/build-admin-assets.py`. Script sinh template trong `administration.views.js`, view PHP và CSS để phục vụ cổng quản trị. Logic API được chia theo feature Catalog, Permissions, Audit, Staff, Tuition, Payroll, Timekeeping, LeaveRequests, Scheduling và Dashboard. Bản `/admin` dùng PHP/MySQL và giữ nguyên bố cục/menu/form đã chốt.

Kiểm chứng local ngày 11/11 gồm suite PHP core, API nền, API Admin và SQL trên DB `_test`, nâng cấp/khôi phục thử, lint PHP/JavaScript, structure/hash và build image ứng dụng. Kết quả cuối đạt 71 kiểm tra PHP core, 81 API nền, 210 API quản trị và 98 ca SQL, tổng 460. Nâng cấp 003/004→005 và backup/restore trên DB thử đạt. Lint 225 file PHP, cú pháp 35 file JavaScript cùng hai demo, structure/hash và build image application đạt. Trình duyệt đã mở đủ 10 màn Admin với API thật, kiểm tra lịch tháng 42 ô, 5 nhóm × 8 quyền, form khóa/nhân sự và ghi nhận console không có lỗi.

Quyền/nhóm mới có hiệu lực ở request kế tiếp, kể cả khi JWT còn chứa vai trò cũ. Việc sửa ma trận/gán nhóm đều có audit trước/sau và actor. Tra cứu audit tổng quát có tại menu Kiểm toán & Giám sát.

Dữ liệu thử được dọn ngày 11/11/2026 sau khi chủ đồ án nghiệm thu demo. Đợt dọn gồm DEMO-A1, các khóa MAU/CRUD và tài khoản kiểm tra tạm. Backup và bằng chứng kiểm tra phục hồi lưu riêng trong `.cache`, được Git bỏ qua. Bộ test tự động CI tiếp tục xác minh nghiệp vụ trên DB `_test`. Source giữ giao diện gốc trong reference và cổng Admin PHP/MySQL.

### Kiểm thử

```powershell
pwsh -File backend/scripts/test.ps1
```

Script tạo MySQL riêng và chạy core, luồng cũ, suite administration và SQL regression. Không chạy integration trên database đang dùng. Muốn chạy riêng suite mới trên DB thử đã init, cấu hình TEST_WITH_DB=1 và DB_NAME kết thúc `_test`, sau đó `composer test:admin`.

### 12.2. Tuyển sinh / Điều phối

Người 1 giữ feature `Admissions`, routes/service/repository và màn điều phối. Triển khai trực tiếp vào các file khung hiện có. Cổng `/staff` dùng chung PHP shell, CSS, dialog và Ajax với `/admin`. Menu Admin có thêm Đăng ký khóa học và Tuyển sinh & Ghép người dạy. Nội dung màn ghép lấy từ `docs/demo/index.html`, phần `staff-intake`, giữ luồng 4 bước. Mẫu gốc giữ nguyên hash.

Prefix API là `/api/academic/admissions`. Các route yêu cầu Bearer JWT, trả `{success:true,data:...}`. Danh sách có `items,total,page,perPage`, mặc định 20 và tối đa 100 bản ghi/trang. `q` tìm tên/mã/liên hệ, `trangThai` dùng giá trị DB hoặc `san_sang` ở danh sách đề xuất.

| Method và route | Dữ liệu / kết quả | Quyền |
| --- | --- | --- |
| GET `/registrations` | Đọc đăng ký trọn khóa, học viên, phụ huynh, giá snapshot, lớp và trạng thái | Admin hoặc Giáo vụ có `TiepNhanYeuCau.view` |
| GET `/lookups?q=...` | Môn/khối/khu vực/cơ sở active và tối đa 100 hồ sơ học viên khớp tìm kiếm | Như trên |
| GET `/requests`, GET `/requests/:id` | Yêu cầu, liên hệ, lịch yêu cầu, người tiếp nhận | Như trên |
| POST `/requests` | Tạo nhu cầu với lịch yêu cầu, trạng thái `moi`, HTTP 201 | `TiepNhanYeuCau.add` |
| PUT `/requests/:id` | Cập nhật đầy đủ nhu cầu, liên kết hồ sơ học viên trước khi gửi đề xuất | `TiepNhanYeuCau.edit` |
| POST `/requests/:id/receive` | Body `{}`, nhận yêu cầu chưa phân công, `moi` sang `dang_tim` | `TiepNhanYeuCau.edit` |
| GET `/requests/:id/candidates` | Người dạy phù hợp tất cả khung giờ, chuyên môn, cấp lớp, khu vực và hình thức | `TiepNhanYeuCau.view` |
| POST `/requests/:id/proposals` | `{nhanSuId,hocPhiDeXuat?,ghiChu?}`, tạo đề xuất chờ hai bên, HTTP 201 | `TiepNhanYeuCau.add` |
| GET `/proposals` | Giáo vụ theo phạm vi cơ sở; phụ huynh theo con/người gửi; người dạy theo hồ sơ của mình | Giáo vụ có quyền tiếp nhận, bên phản hồi có quyền xem vận hành |
| POST `/proposals/:id/respond` | `{trangThai:"dong_y" hoặc "tu_choi",lyDo?}` | Đúng phụ huynh hoặc người dạy trên đề xuất |

Giáo vụ phải có hồ sơ nhân viên `dang_lam`. Nhân viên gắn cơ sở chỉ đọc/xử lý yêu cầu thuộc cơ sở đó hoặc chưa chọn cơ sở. Học viên/đăng ký chưa có lớp được tiếp nhận chung; học viên có lớp hiện hành chỉ xuất hiện trong phạm vi cơ sở có lớp đó. Admin có phạm vi toàn trung tâm. API lấy actor từ JWT và tra DB, từ chối trường actor/trạng thái/phản hồi do máy khách tự thêm.

Body nhu cầu có `hocVienId?`, `hoTenLienHe?`, `sdtLienHe?`, `emailLienHe?`, `monHocId`, `capLopId`, `loaiLopMongMuon`, `coSoMongMuonId?`, `hinhThuc`, `khuVucId?`, `diaChiHoc?`, `nganSachMin?`, `nganSachMax?`, `donViNganSach?`, `mucTieu?`, `ghiChu?`, `nguon`, `lichYeuCau`. Lịch là mảng `{thu,gioBatDau,gioKetThuc}`, thứ 2–8, bắt đầu nhỏ hơn kết thúc, tối thiểu một khung giờ, các khung cùng thứ không chồng nhau. Khách tư vấn chưa có hồ sơ cần tên và số điện thoại liên hệ. Liên kết học viên/phụ huynh trước khi gửi đề xuất để có đúng người phản hồi.

Ngân sách cần đơn vị rõ ràng. Học phí hồ sơ người dạy là giá tư vấn theo buổi, API chỉ so trực tiếp với ngân sách `theo_buoi`. Ngân sách theo giờ/khóa hoặc đơn vị lịch sử được giữ đúng đơn vị để giáo vụ đối chiếu khi tư vấn, trả cờ `nganSachCanThoaThuan`; không quy đổi thành giá buổi khi thiếu thời lượng/tổng buổi. Học phí đề xuất mới luôn là trọn khóa. Các trường lương/đơn giá nội bộ/ngân hàng được loại khỏi response matching cho mọi cổng.

Matching kiểm tra mọi lịch yêu cầu nằm trong lịch rảnh. Loại người dạy có ca thực tế tương lai còn hiệu lực trùng thứ/giờ, hoặc lịch tuần của lớp sắp/đang học có ngày hiệu lực tương lai trùng yêu cầu. Khi tạo đề xuất khóa yêu cầu/người dạy và kiểm tra lại matching. Cặp yêu cầu/người dạy giữ khóa UNIQUE sẵn có, gửi trùng trả 409. Nhu cầu đã gửi đề xuất được giữ nguyên tiêu chí đã gửi cho hai bên.

Đề xuất mới có `tt_nhan_su=cho`, `tt_phu_huynh=cho`. Mỗi bên tự phản hồi, lý do từ chối bắt buộc và lưu riêng từng bên, actor phụ huynh và thời gian server được ghi vào cột tương ứng. Giáo vụ/Admin chỉ theo dõi phản hồi. Gửi lại cùng phản hồi trả kết quả đã lưu, thay phản hồi đã chốt trả 409. Khóa yêu cầu trước đề xuất để tuần tự hóa phản hồi; khi hai bên cùng đồng ý, yêu cầu thành `da_chot`, xuất hiện ở bước bàn giao. Đề xuất khác của yêu cầu đã chốt không thể thành ứng viên được chọn tiếp. Trạng thái này ghi nhận thống nhất người dạy, Admin tiếp tục xếp lớp độc lập thanh toán qua luồng đã có.

Tạo đề xuất/phản hồi ghi audit và thông báo web trong cùng transaction, khóa chống trùng theo đề xuất/sự kiện/người nhận. Thông báo phản hồi gửi người tiếp nhận, khi đủ hai đồng ý gửi thêm Admin. Màn phản hồi trong cổng phụ huynh/người dạy do người 2/3 nối vào các API trên; worker/email theo phân công thông báo chung.

Kiểm chứng local ngày 12/11/2026 đạt 315 kiểm tra HTTP/MySQL quản trị, gồm 105 kiểm tra mới cho tuyển sinh. Kết hợp 71 core, 81 API nền và 98 ca SQL là 565 kiểm tra. Luồng API chạy trên DB riêng `_test`, gồm sai quyền, khác phụ huynh/người dạy, giới hạn cơ sở, tất cả lịch yêu cầu, xung đột lịch tuần/ca thực tế, đơn vị ngân sách, chống trùng và lịch sử phản hồi. Đã thử trình duyệt bằng Admin và Giáo vụ với bản DB thử riêng, từ form tiếp nhận đến tạo đề xuất chờ phản hồi, xem bàn giao và chuyển màn Admin xếp lớp. Cổng phụ huynh/người dạy tiếp tục theo phân công nhóm.

### 12.3. Tám màn Giáo vụ / Điều phối

Cổng `/staff` mở ở Tổng quan công việc, giữ 8 mục và bố cục từ mẫu `docs/demo/index.html`. Màn dùng chung PHP shell, sidebar, font/màu, bảng, dialog, lịch và Ajax với Admin. Các feature được triển khai ngay trong file khung hiện có. Tài khoản Giáo vụ cần hồ sơ nhân viên `dang_lam`, quyền chức năng và phạm vi cơ sở phù hợp. Các API chọn người dạy cho lịch trả hồ sơ vận hành an toàn, chỉ Admin xem đơn giá/lương.

Theo điều chỉnh giao diện ngày 12/11/2026, tên bảng, mã BR/DB và các đoạn mô tả ràng buộc được lưu trong tài liệu. UI dùng nhãn thao tác và trạng thái ngắn gọn. Luồng xếp học bù nằm tại Thời khóa biểu → Xếp ca học mới → Loại buổi học → Buổi học bù. Các nút tạo học bù riêng đã được gỡ. Bộ tạo giao diện áp dụng cách trình bày này khi lấy mẫu index.

Danh sách học viên hiển thị `trangThaiHocTap` được suy ra từ hồ sơ, đăng ký và ghi danh thực tế. Hồ sơ đang hoạt động có đăng ký chưa xếp lớp hiện `cho_xep_lop`, hồ sơ chưa đăng ký/chưa xếp hiện `chua_xep_lop`, lớp chưa bắt đầu hiện `da_xep_lop`, lớp đang học hiện `dang_hoc`. `trangThai` tiếp tục mô tả hồ sơ. Trạng thái thu tiền thuộc hóa đơn. Sĩ số chỉ tăng khi Admin ghi danh học viên vào lớp.

**Xem trước lịch đổi.** `GET /api/academic/leave-requests/personal` trả `ngay`, `gioBatDau`, `gioKetThuc` của lịch hiện tại. Với người dạy chính, `lichDeXuat` chứa ba trường tương ứng hoặc `null` khi không đọc được đề xuất. Giao diện dừng duyệt đơn đổi lịch thiếu khung giờ hợp lệ. Server kiểm tra lại khi duyệt.

DELETE `/api/academic/scheduling/sessions/{id}` dành cho Admin/Giáo vụ có `VanHanhBuoiHoc.edit` để xóa ca xếp nhầm. Server khóa lớp, ca và phân công, kiểm giờ bắt đầu trên DB. Ca phải đang dự kiến, chưa diễn ra, chưa có check-in/checkout/công/học vụ. Đơn nghỉ, ca bù nguồn, bài tập, chứng từ và đề nghị điều chỉnh công liên quan được kiểm trước khi xóa. Ca bù chưa dùng được gỡ liên kết học viên cùng phân công trong một transaction. Audit giữ actor và dữ liệu ca trước khi xóa. Nghỉ cả lớp vẫn do Admin duyệt. Khi lưu lịch, `coSoId=null` chỉ địa điểm tại nhà, bỏ trường này dùng cơ sở của lớp, ca online lưu cơ sở NULL.

Danh sách ca trả `lyDoKhongXoa` từ cùng điều kiện kiểm tra mà thao tác DELETE sử dụng. Giao diện hiển thị nguyên nhân cụ thể khi ca bị chặn và chỉ hiện nút xóa cho ca đủ điều kiện tại thời điểm tải. Server kiểm tra lại trong transaction khi xóa để xử lý dữ liệu thay đổi sau khi mở lịch. Danh sách người dạy cho Giáo vụ có thêm `lichRanh` phục vụ xếp ca, giữ riêng các trường tiền lương/ngân hàng. Lỗi không khớp chuyên môn và lỗi ngoài lịch rảnh có thông báo riêng.

| Màn | Thao tác đã nối API |
| --- | --- |
| Tổng quan công việc | Đếm yêu cầu mới/đang tìm người, đơn cá nhân chờ, ca bù và hóa đơn còn cần xử lý; danh sách việc chờ, lối tắt |
| Tuyển sinh & Ghép lớp | Tiếp nhận, tìm người dạy, đề xuất và theo dõi phản hồi theo mục 12.2 |
| Thời khóa biểu & Lưu lịch bù | Lịch tuần/tháng, lọc, xếp/sửa ca, lặp tuần, người dạy/trợ giảng/phòng, bù cá nhân/cả lớp theo buổi gốc |
| Danh sách Lớp & Sĩ số | Khóa/lớp, sĩ số, người dạy/trợ giảng, lịch tuần và danh sách học viên; Admin tiếp tục giữ thao tác xếp lớp |
| Học viên & ĐK Khóa | Tạo/sửa hồ sơ, liên kết một phụ huynh, đăng ký khóa theo giá snapshot, tra cứu đăng ký |
| Hồ sơ Phụ huynh | Tìm, tạo/sửa thông tin liên hệ, xem nhiều con, thêm học viên gắn phụ huynh; Admin cấp tài khoản |
| Duyệt nghỉ cá nhân & Học bù | Duyệt/từ chối đơn cá nhân, xem yêu cầu nghỉ cả lớp, sổ bù cá nhân và mở form lưu bù theo thỏa thuận |
| Hóa đơn trọn khóa & Thu phí | Nháp từ đăng ký, phát hành/thông báo phụ huynh, số dư/phiếu thu, in/lưu PDF; Admin xác nhận thu |

API bổ sung trong prefix `/api/academic/academic-affairs` gồm GET `/dashboard`, `/people`, `/rooms`, `/courses`, `/makeups`, `/notifications`; POST `/notifications/{id}/read`; GET/POST `/students/{id}/registrations`; POST `/students` tạo học viên và đăng ký khóa tùy chọn trong một transaction. Khóa đăng ký đang mở giữ giá tại lúc đăng ký. Gửi lại đăng ký còn hiệu lực trả bản ghi đã có.

POST `/api/academic/scheduling/operations-sessions` và PUT cùng đường dẫn `/{id}` dùng chung bộ lưu lịch của Admin, kiểm quyền vận hành. Kiểm chuyên môn và lịch rảnh người dạy, phạm vi cơ sở, xung đột người/phòng, vai trò trợ giảng và buổi đã check-in/chốt công. Lặp tuần lưu nguyên khối, lỗi một ca rollback cả khối. Bù cá nhân lưu liên kết học viên/buổi gốc và người xếp, đơn nghỉ tùy chọn. Giáo vụ duyệt cá nhân tại POST `/api/academic/leave-requests/personal/{id}/decide`; GET `/personal` và `/class-overview` phục vụ danh sách. Duyệt cá nhân giữ trạng thái lớp, Giáo vụ cập nhật lịch đã thỏa thuận qua bộ lịch. Chỉ Admin xử lý nghỉ cả lớp và điều chỉnh công.

GET/POST `/api/finance/tuition/invoices`, GET `/invoices/{id}`, POST `/invoices/{id}/publish` xử lý hóa đơn từ đăng ký trọn khóa. Tổng tiền lấy snapshot, phát hành lưu actor/giờ server và thông báo DB. API tạo và phát hành gọi lặp an toàn. POST `/invoices/{id}/receipts` chỉ Admin, yêu cầu mã chứng từ, kiểm số dư và chống lặp phiếu. Trang Giáo vụ xem kết quả thu. Adapter payOS và webhook được mô tả ở mục QR/payOS; chưa kích hoạt credentials/kênh public. Worker email tiếp tục theo tiến độ riêng.

Chuông thông báo của Giáo vụ tại `/app` lấy bản ghi của tài khoản hiện tại, đánh dấu đọc bằng API sở hữu. Hồ sơ phụ huynh mới vẫn được tìm thấy trước khi liên kết con/cấp tài khoản. Học viên và hóa đơn được giới hạn theo cơ sở phụ trách. Source tham chiếu giữ nguyên hash, sử dụng schema 008 hiện hành.

Kiểm chứng local ngày 12/11/2026 đạt 409 kiểm tra HTTP/MySQL quản trị, 71 core, 81 API nền và 98 ca SQL, tổng 659. Nâng cấp 003/004→005 và khôi phục thử đạt. Trình duyệt đã mở cả 8 màn bằng tài khoản Giáo vụ trên DB `_test` riêng, thử tạo phụ huynh, tạo học viên kèm khóa, sửa hồ sơ, tạo/phát hành hóa đơn, đọc thông báo, lưu ca thường/bù và từ chối ca trùng. Lần kiểm tra bổ sung đã xác nhận trạng thái chờ xếp lớp, chọn cơ sở, lưu ca thứ ba trong ngày cho một người dạy và xóa ca chưa diễn ra bằng Giáo vụ. Kiểm tra giao diện tiếp theo xác nhận thông báo cơ sở trống, lịch rảnh của người dạy, nguyên nhân chặn xóa ca có đơn nghỉ và hộp xác nhận xóa chỉ có nội dung cùng nút xác nhận/hủy. Lint 225 file PHP, cú pháp 35 file JavaScript frontend cùng portal/prototype và kiểm tra cấu trúc/hash đạt. Dữ liệu kiểm thử được giữ trong môi trường thử tạm rồi dọn sau kiểm chứng.

### 12.4. Cổng Phụ huynh đồng bộ giao diện ngày 15/11/2026

Cổng Phụ huynh dùng cùng `/login` và `/app`, lấy bố cục từ năm màn `parent-*` trong `docs/demo/index.html`. Source nằm trong ba file hiện có tại `frontend/src/modules/people/features/parents/`. Sidebar, header, màu sắc, bảng, nút, hộp thoại và lịch dùng kiểu giao diện chung với Admin/Giáo vụ.

- Tổng quan theo con hiển thị buổi học gần nhất, bài tập, lịch sắp tới và tổng học phí đã phát hành. Chọn con cập nhật toàn bộ dữ liệu các màn.
- Lịch có chế độ tuần, tháng và danh sách. Buổi bù được đánh dấu trong lịch. Chi tiết buổi học hiển thị nội dung, người dạy theo phân công, cơ sở/phòng và chuyên cần. Đơn nghỉ chỉ chọn buổi sắp diễn ra của học viên đó.
- Bài tập và kết quả đọc sổ theo dõi, điểm, nhận xét và URL đề bài đã lưu. Liên kết tải PDF xuất hiện khi có tệp. Chưa có tệp hiển thị trạng thái chưa giao/cập nhật.
- Học phí hiển thị hóa đơn và lịch sử giao dịch theo con, có xem/in hóa đơn và gửi thông báo chuyển khoản. Số tiền đã thu cập nhật sau khi Admin xác nhận. Gửi lại dùng yêu cầu đang chờ của hóa đơn. Thông tin chuyển khoản được Trung tâm cung cấp trong thông báo học phí.
- Đơn nghỉ hiển thị lịch sử và lý do từ chối của Giáo vụ. Backend giữ phạm vi học viên/phụ huynh, lịch bù cá nhân và khóa học viên khi nhận yêu cầu để ngăn tạo đơn trùng đồng thời.
- Đề xuất người dạy có hộp xác nhận đồng ý/từ chối và nhập lý do. Chuông thông báo có bảng xem nhanh, đánh dấu đã đọc và trang xem tất cả. Đổi mật khẩu, đăng xuất tiếp tục dùng API xác thực chung.

Các thao tác gọi API hiện có, lỗi kết nối hiển thị thông báo để thử lại. Dữ liệu mẫu và nhánh ghi giả cục bộ của cổng Phụ huynh đã được gỡ. Payment API giữ luồng thông báo/chờ đối soát khi chưa cấu hình cổng; adapter payOS đã có mã kiểm chứng giao dịch, chỉ kích hoạt sau cấu hình kênh và webhook công khai theo mục QR/payOS.

### 12.5. Khôi phục tài khoản qua email

Luồng quên mật khẩu gửi OTP trực tiếp qua SMTP đến email đã đăng ký. API không trả mã, giao diện không tự điền mã. OTP lưu dạng HMAC, hết hạn sau 10 phút, chỉ dùng một lần, giới hạn gửi lại 60 giây và tối đa 5 lần nhập sai. Khóa hàng tài khoản bảo vệ thao tác gửi/tiêu thụ mã đồng thời. SMTP lỗi không ghi nhận mã mới. Mã cũ phát hành theo cơ chế thử nghiệm phải được gửi lại. Đổi mật khẩu thu hồi các phiên cũ. Mailpit dùng kiểm thử local; SMTP thật cần cấu hình riêng. Worker email thông báo nghiệp vụ vẫn chưa triển khai.

### 12.6. Cổng Giáo viên ngày 17/11/2026

Cổng dùng `frontend/src/modules/people/features/teachers/teachers.html`, `teachers.css`, `teachers.js` và CSS dùng chung đã bóc từ index. Đăng nhập chung `/login`, PHP chọn giao diện tại `/app` theo vai trò `GIAO_VIEN`. Tám màn gồm tổng quan/đề xuất, lịch cá nhân, vận hành ca, sổ buổi học/chấm bài, lớp phụ trách/lịch rảnh, ghép lớp/ứng tuyển, đơn từ và bảng công cá nhân. Thanh điều hướng có bảy mục. Sổ buổi học mở từ chi tiết ca. Mỗi học viên hiển thị tên và lớp trong hàng thu gọn, bấm để mở điểm danh/chấm bài/nhận xét. Bảng công chỉ liệt kê các ca đã có check-in trong tháng đang chọn. Lịch dùng các thành phần CSS tuần/tháng chung với Admin/Giáo vụ, có chọn tháng, bộ lọc lớp và tải lại dữ liệu khi chuyển màn. Ca đã check-in hoặc hoàn tất vẫn có trên lịch. Tổng quan lấy ca đúng ngày máy chủ, loại ca hủy/đổi khỏi việc cần dạy hôm nay. Khối ca hôm nay và bảng phân công tuần hiện tại từ Thứ Hai đến Chủ Nhật bám bố cục index, dùng trạng thái check-in/out thực tế và liên kết mở đúng tuần trên thời khóa biểu. Hồ sơ chuyên môn, sửa thông tin cá nhân và đăng xuất nằm trong menu avatar. Lịch rảnh đã đăng ký hiển thị bằng lưới tuần/tháng, lấy các khung giờ lặp theo thứ trong tuần. Hồ sơ cá nhân hiển thị cùng thời khóa biểu lịch rảnh tuần/tháng. Thêm lịch từ nút Thêm lịch rảnh hoặc ngày trên lịch, bấm khung giờ để sửa/xóa và xác nhận trước khi xóa. Hộp nhập kiểm tra ngay giờ bắt đầu/kết thúc và giao nhau cùng thứ, đánh dấu trường lỗi và khóa nút Lưu đến khi hợp lệ. Mỗi thao tác chỉ cập nhật một khung giờ, khóa hồ sơ người dạy khi kiểm tra trùng và ghi audit. Biểu mẫu sửa thông tin cá nhân được tách khỏi việc chỉnh lịch rảnh. Ô nhập giờ của cổng Giáo viên dùng HH:mm 24 giờ. Điều chỉnh công và hạn nộp bài tách ngày/giờ, ghép về datetime local khi gửi API. Biểu mẫu kiểm tra ngay giờ sai định dạng, thiếu ngày/giờ, kết thúc trước bắt đầu, Check-out trước Check-in và thời điểm đổi lịch đã qua. Thông báo lỗi thời gian từ API sử dụng nhãn tiếng Việt. Bảng công hiển thị lý do khi ca đã check-out có 0 phút tính công theo snapshot lịch.

| API | Công dụng |
| --- | --- |
| GET `/api/academic/attendance/workspace` | Hồ sơ của mình, lớp/lịch được phân công, phút công và đơn đã gửi |
| GET `/api/academic/attendance/sessions/:id` | Ca được phân công, danh sách học viên, sổ, bài tập và revision |
| POST `/api/academic/attendance/sessions/:id/checkin` hoặc `/checkout` | Body rỗng, ghi giờ MySQL và giữ timestamp khi gọi lại |
| PUT `/api/academic/attendance/sessions/:id/log` | Lưu chủ đề, nội dung, liên kết bài giảng, bài tập và học vụ từng học viên |
| POST `/api/academic/attendance/requests` | Gửi `nghi_day`, `doi_lich` hoặc `dieu_chinh_cong` |
| POST `/api/people/teachers/me/availability` | Thêm khung giờ rảnh của giáo viên đang đăng nhập |
| PUT `/api/people/teachers/me/availability/:id` | Sửa một khung giờ rảnh thuộc hồ sơ cá nhân |
| DELETE `/api/people/teachers/me/availability/:id` | Xóa một khung giờ rảnh thuộc hồ sơ cá nhân, có audit |
| PUT `/api/people/teachers/me/profile` | Cập nhật họ tên, email, ngày sinh, giới tính, liên hệ, giới thiệu, đơn vị công tác và lịch rảnh |
| GET `/api/people/teachers/me/opportunities` | Yêu cầu học còn mở và khớp hồ sơ/lịch của giáo viên |
| POST `/api/people/teachers/me/opportunities/:id/apply` | Ứng tuyển qua bảng đề xuất hiện có |
| GET `/api/academic/admissions/proposals`, POST `/:id/respond` | Xem đề xuất của mình, xác nhận hoặc từ chối kèm lý do |
| GET `/api/communication/notifications`, POST `/read-all` hoặc `/:id/read` | Thông báo theo tài khoản |

Check-in/out khóa người dùng → ca → phân công, kiểm tra lại phân công và kỳ công trước khi ghi. API lấy `NOW()` từ MySQL, trigger 004 giữ snapshot lịch, tính giao thời gian và cờ trễ. Giáo viên dạy chính thao tác ca được phân công. Ca hủy/đổi và kỳ đã khóa chặn thao tác ghi mới. Yêu cầu điều chỉnh vẫn gửi được cho Admin xem xét theo quy trình hiện hành. API trả các trường công cần dùng và loại đơn giá/tiền lương khỏi dữ liệu giáo viên.

Sổ buổi học yêu cầu đã check-in. Backend kiểm tra danh sách học viên theo ngày ghi danh và phạm vi bù cá nhân. Mỗi buổi/học viên cập nhật một dòng sổ, một điểm bài chấm, bốn trạng thái điểm danh và các nhận xét. Bài tập của buổi được cập nhật trong bảng `bai_tap`. Các liên kết bài giảng/đề bài dùng HTTP(S) hoặc đường dẫn tuyệt đối nội bộ đã lưu. `revision` dựa trên dữ liệu hiện có ngăn ghi đè sổ vừa thay đổi. Nội dung, bài tập và điểm danh lưu cùng giao dịch. Thông báo nhận xét được gửi vào tài khoản phụ huynh của học viên.

Đơn nghỉ cả lớp lưu `yeu_cau_nghi_lop` để Admin duyệt. Đề nghị đổi lịch lưu `don_xin_nghi` với đối tượng `day_chinh`, lý do chứa ngày/giờ đề xuất để Giáo vụ xem và xử lý theo luồng hiện có. Việc duyệt đơn và cập nhật lịch là hai thao tác của Giáo vụ. Yêu cầu chỉnh công lưu `dieu_chinh_cong`, giữ giờ gốc và giờ đề nghị, chỉ Admin có quyền quyết định và áp dụng. Mỗi ca/loại đơn có tối đa một đơn đang chờ của người gửi.

Ứng tuyển kiểm tra lại chuyên môn, khu vực, lịch rảnh, xung đột lịch và trạng thái yêu cầu trước khi tạo `de_xuat_nhan_su`. Giáo viên ứng tuyển có phản hồi `dong_y`, phụ huynh tiếp tục ở `cho`. Cả hai đồng ý mới bàn giao Admin xếp lớp. Gọi lại cùng ứng tuyển trả đề xuất đã có. Danh sách cơ hội chỉ trả nhu cầu, môn/khối, hình thức và lịch, giữ thông tin liên hệ gia đình trong các luồng có quyền. Các thao tác ghi có audit. Hồ sơ cá nhân chỉ nhận các trường được phép, quyền tài khoản, trạng thái hợp tác và đơn giá tiếp tục do Admin quản lý.

Bộ kiểm thử chạy trên DB `_test` gồm quyền theo người/ca, chống giả giờ và sửa đơn giá, ghi sổ trước check-in, revision cũ, học viên ngoài ca, lặp check-in/out, khóa kỳ, ba loại đơn/đúng người duyệt, điều chỉnh 18:10–19:30 thành 80 phút/trễ và ứng tuyển → phản hồi phụ huynh. Kiểm tra giao diện trên trình duyệt có lưu sổ/tải lại, đơn từ, phản hồi/ứng tuyển, hồ sơ/lịch rảnh và responsive. Gia sư vẫn chờ triển khai cổng riêng theo phân công nhóm.

### 12.7. Cổng Trợ giảng ngày 22/11/2026

Cổng Trợ giảng xây dựng riêng cho vai trò `TRO_GIANG`, mã nguồn backend đặt tại `backend/app/Modules/People/Features/Assistants/` (Controller, Filter, Service, Repository, Validator, Model, Routes) và frontend tại `frontend/src/modules/people/features/assistants/assistants.html`, `assistants.css`, `assistants.js`. Đăng nhập chung tại `/login`, PHP `Portal.php` chọn giao diện tại `/app` theo vai trò `TRO_GIANG`.

Giao diện SPA đồng bộ hoàn toàn thiết kế, bố cục và thao tác với cổng Giáo viên (tái sử dụng `AccountUI` cho hồ sơ cá nhân, đổi mật khẩu, đăng xuất và lịch rảnh cá nhân), áp dụng đúng phạm vi quyền Trợ giảng theo xác nhận ngày 22–23/11/2026:
1. **Tổng quan hỗ trợ:** 4 thẻ thống kê thực từ DB (ca hôm nay, lớp hỗ trợ, ca tuyển Trợ giảng phù hợp, phút công tháng này — không hiển thị tiền/thù lao), banner ca hôm nay mở chi tiết ca, bảng ca phân công trong tuần, danh sách đề xuất tuyển Trợ giảng phù hợp, lối tắt công việc và thông báo gần đây.
2. **Lịch ca trợ giảng & Check-in / Check-out trực tiếp từ lịch:** Không còn mục Check-in / Check-out riêng trên sidebar và không còn dropdown chọn ca; đồng bộ 3 chế độ xem `Lịch Tuần` / `Lịch Tháng` / `Danh sách` cho cả Giáo viên và Trợ giảng. Bấm trực tiếp vào một ca trên lịch mở chi tiết ca đó kèm nút Check-in / Check-out theo giờ máy chủ `NOW()`, xem hiện diện, phút tính công giao khung lịch (kèm lý do khi 0 phút), cờ đi trễ, kỳ công, mở sổ buổi học và gửi đơn. Check-in/out của Trợ giảng hoạt động độc lập, không thay đổi `buoi_hoc.trang_thai`.
3. **Sổ buổi học & Chấm bài:** Tải từ `GET /api/people/assistants/sessions/:id` và lưu qua `PUT /api/people/assistants/sessions/:id/log` (đồng bộ giao diện `<details>` từng học viên như Giáo viên: chủ đề/nội dung buổi học, điểm danh 4 mức, chấm điểm bài tập giấy `0–10`, mức tiếp thu `1–5`, thái độ, nhận xét bài tập/buổi học/hướng cải thiện, tên/hạn nộp/nội dung bài tập). **Trợ giảng không được gắn hoặc chỉnh sửa tệp đề bài PDF (`fileDeBaiUrl`)** — backend chặn HTTP `403` và bảo toàn URL PDF nếu Giáo viên chính đã gắn trước đó (UI chỉ hiển thị nút mở xem đề bài đã giao nếu có).
4. **Lớp hỗ trợ & Lịch rảnh:** Bảng lớp đang hỗ trợ (Xem lịch, Danh sách học viên che thông tin liên hệ gia đình và tài chính) kết hợp **Thời khóa biểu lịch rảnh** (Lịch Tuần/Lịch Tháng, thêm/sửa/xóa khung giờ lặp hàng tuần qua `/api/people/assistants/availability`, hiển thị đồng bộ cả trong Hồ sơ cá nhân `AccountUI` cho cả Giáo viên và Trợ giảng).
5. **Đề xuất & Ứng tuyển ca (`006_shift_recruitment`):** Giáo vụ đăng đề xuất tuyển Giáo viên (`day_chinh`) hoặc Trợ giảng (`tro_giang`) cho ca sắp diễn ra qua `POST /api/academic/scheduling/openings` (tại màn `Đề xuất & Duyệt ứng tuyển` hoặc nút nhanh từ chi tiết ca trên thời khóa biểu). Giáo viên chỉ thấy/ứng tuyển `day_chinh`; Trợ giảng chỉ thấy/ứng tuyển `tro_giang`. Backend kiểm tra đầy đủ chuyên môn (`nhan_su_mon`), hình thức (`hinh_thuc_day`), khu vực (`nhan_su_khu_vuc`), lịch rảnh (`nhan_su_lich_ranh`), không trùng lịch (`phan_cong_buoi_hoc`), kỳ công mở và chống ứng tuyển/duyệt trùng. Khi Giáo vụ duyệt qua `POST /api/academic/scheduling/applications/:id/review`, hệ thống tạo phân công chính thức (`phan_cong_buoi_hoc`) đưa ca lên thời khóa biểu cá nhân mà **không sửa lịch lớp/buổi học**; đơn chờ duyệt hoặc từ chối (kèm lý do) không hiển thị như ca đã phân công.
6. **Đơn nghỉ cá nhân / Đổi giờ / Công:** Chỉ cho phép gửi **Xin nghỉ cá nhân** (`bao_ban`, lưu `don_xin_nghi` với `doi_tuong='tro_giang'`, Giáo vụ duyệt), **Đổi giờ hỗ trợ** (`doi_gio`, Giáo vụ duyệt) và **Điều chỉnh công** (`dieu_chinh_cong`, Admin duyệt). **Không cho phép gửi đơn nghỉ cả lớp (`nghi_day` / `yeu_cau_nghi_lop`)**.
7. **Bảng công cá nhân:** Đồng bộ cổng Giáo viên (chọn tháng, nút `In bảng công`, tổng giờ/phút công, số ca đã check-out, trạng thái kỳ công theo tháng từ `periods`, nút `Xem ca` và `Điều chỉnh` cho từng ca — tuyệt đối không hiển thị đơn giá, thù lao, tổng tiền hay tài khoản ngân hàng).

| API | Phương thức | Mô tả và quyền |
| --- | --- | --- |
| `/api/people/assistants/workspace` | GET | Tải tổng quan, danh sách ca, lớp hỗ trợ, đơn từ, kỳ công (`periods`), hồ sơ chuyên môn kèm lịch rảnh và tóm tắt tháng hiện tại (không tiền/ngân hàng) |
| `/api/people/assistants/sessions/:id` | GET | Chi tiết ca học, danh sách học viên kèm sổ điểm danh/chấm điểm/nhận xét, bài tập và mã revision |
| `/api/people/assistants/sessions/:id/checkin` | POST | Trợ giảng check-in ca phân công; body rỗng; giờ máy chủ; không đổi `buoi_hoc.trang_thai` |
| `/api/people/assistants/sessions/:id/checkout` | POST | Trợ giảng check-out ca phân công; body rỗng; giờ máy chủ; cập nhật phút tính công |
| `/api/people/assistants/sessions/:id/log` | PUT | Lưu sổ buổi học, điểm danh, điểm bài tập giấy, nhận xét và thông tin bài tập (chặn `fileDeBaiUrl` bằng `403`, bảo toàn PDF giáo viên chính đã gắn, kiểm tra `revision`, ghi audit) |
| `/api/people/assistants/sessions/:id/attendance` | PUT | Lưu riêng điểm danh 4 mức (tương thích ngược, không ghi đè điểm/nhận xét) |
| `/api/people/assistants/availability` (`/:id`) | POST / PUT / DELETE | Trợ giảng tự thêm/sửa/xóa lịch rảnh cá nhân lặp hàng tuần (chống trùng giờ, giới hạn 100 khung, ghi audit) |
| `/api/people/assistants/requests` | POST | Chỉ nhận `bao_ban` (nghỉ cá nhân), `doi_gio` (đổi giờ hỗ trợ) và `dieu_chinh_cong` (điều chỉnh công); từ chối `nghi_day` (nghỉ cả lớp) |
| `/api/academic/scheduling/openings` | GET / POST | Giáo vụ/Admin quản lý đề xuất tuyển ca (`de_xuat_tuyen_ca`); Giáo viên chỉ xem `day_chinh`, Trợ giảng chỉ xem `tro_giang` kèm đánh giá điều kiện |
| `/api/academic/scheduling/openings/:id/close` | POST | Giáo vụ/Admin đóng đề xuất đang mở và chuyển các đơn chờ sang từ chối |
| `/api/academic/scheduling/openings/:id/apply` | POST | Giáo viên/Trợ giảng ứng tuyển đúng vị trí vào ca khớp chuyên môn, hình thức, khu vực, lịch rảnh và không trùng lịch (`ung_tuyen_ca`) |
| `/api/academic/scheduling/applications/:id/review` | POST | Giáo vụ/Admin duyệt (tạo `phan_cong_buoi_hoc`, không đổi lịch ca) hoặc từ chối kèm lý do bắt buộc |

Ràng buộc bảo mật & nghiệp vụ:
- Quyền: Nhóm vai trò `TRO_GIANG` chỉ sở hữu quyền `VanHanhBuoiHoc` (view + edit) và `ChamCongLuong = 0`. Trợ giảng không truy cập luồng đề xuất/ứng tuyển nhu cầu phụ huynh mới (`AdmissionsFilter` dành cho `GIAO_VIEN`/`GIA_SU`), và trong luồng tuyển ca chỉ ứng tuyển vị trí `tro_giang`.
- Che dữ liệu nhạy cảm: `AssistantsModel::stripMoney`, `AuthService::profile` và `ShiftRecruitment` loại bỏ toàn bộ khóa liên quan đến tiền tệ, đơn giá, thù lao, học phí và ngân hàng.
- Hồ sơ cá nhân dùng chung: Cả Giáo viên và Trợ giảng sử dụng chung `AccountUI` (`/api/auth/me/profile`, `/api/auth/change-password`, `/api/auth/logout`) kèm `Thời khóa biểu lịch rảnh`, tự động đồng bộ lại giao diện sau khi lưu vào DB.
- Khả năng tương thích: Schema cộng dồn `006_shift_recruitment` (45 bảng, không phá hủy dữ liệu cũ); phục vụ tại `/app` khi đăng nhập `GIAO_VIEN`, `GIA_SU`, `TRO_GIANG`, `GIAO_VU`, `ADMIN`.

### 12.8. Cổng Gia sư ngày 23/11/2026

Cổng Gia sư xây dựng cho vai trò `GIA_SU`, mã nguồn backend đặt tại `backend/app/Modules/People/Features/Tutors/` (`TutorsController`, `TutorsFilter`, `TutorsService`, `TutorsRepository`, `TutorsValidator`, `TutorsModel`, `Routes`) và frontend tại `frontend/src/modules/people/features/tutors/tutors.html`, `tutors.css`, `tutors.js`. Khi đăng nhập tại `/login` với vai trò `GIA_SU`, `Portal.php` phục vụ `tutors.html` tại `/app`.

Giao diện và luồng thao tác được đồng bộ hoàn toàn với cổng Giáo viên (6 mục điều hướng chính, bỏ mục Check-in / Check-out riêng trên sidebar và bỏ dropdown chọn ca, bấm trực tiếp ca trên thời khóa biểu để Check-in/Check-out bằng giờ máy chủ, đầy đủ sổ buổi học/điểm danh/chấm điểm/nhận xét/gắn đề bài PDF, quản lý lịch rảnh tuần/tháng đồng bộ trong `AccountUI`, đơn nghỉ lớp/đổi lịch/điều chỉnh công, bảng công cá nhân kèm trạng thái kỳ công theo tháng và nút in — che toàn bộ đơn giá/tiền lương/tài khoản ngân hàng).

**Điểm khác biệt nghiệp vụ so với Giáo viên (xác nhận trực tiếp ngày 23/11/2026):**
- **Giáo vụ chỉ xếp Gia sư thuần (`phan_loai` có `gia_su` và không có `giao_vien`) vào ca thuộc lớp kèm gia sư (`loai_lop IN ('kem_1_1', 'kem_1_2')`), không xếp vào lớp nhóm (`loai_lop = 'nhom'`):**
  - Ràng buộc cứng ở backend trong `AdminSchedule::save` (`POST/PUT /api/academic/scheduling/operations-sessions`) và `SchedulingService::assign` (`POST /api/academic/scheduling/sessions/:id/assign`) khi người thao tác là `GIAO_VU` (trả HTTP `400`).
  - Trong luồng tuyển ca (`ShiftRecruitment.php`): tài khoản `GIA_SU` chỉ thấy và được ứng tuyển các đề xuất `day_chinh` thuộc lớp `kem_1_1` / `kem_1_2`; gửi ứng tuyển vào đề xuất lớp `nhom` bị chặn HTTP `403`; khi Giáo vụ mở đề xuất tuyển lớp `nhom`, hệ thống không gửi thông báo tới Gia sư thuần.
  - Trong luồng cơ hội từ nhu cầu phụ huynh (`GET/POST /api/people/tutors/me/opportunities`): chỉ hiển thị và cho phép ứng tuyển yêu cầu có `loai_lop_mong_muon IN ('kem_1_1', 'kem_1_2')` (trả `403` với `nhom`).
  - Giao diện Giáo vụ (`admin-schedule.js`, `shift-recruitment.js`) hiển thị nhãn loại lớp (`Kèm 1:1`, `Kèm 1:2`, `Lớp nhóm`) và tự khóa chọn Gia sư thuần khi Giáo vụ xếp ca lớp nhóm.

| API | Phương thức | Mô tả và quyền |
| --- | --- | --- |
| `/api/people/tutors/me/workspace` | GET | Tổng quan cổng Gia sư: hồ sơ chuyên môn kèm lịch rảnh, danh sách ca được phân công, lớp kèm, đơn từ, kỳ công (`periods`); chỉ `GIA_SU`, che tiền/ngân hàng |
| `/api/people/tutors/me/sessions/:id` | GET | Chi tiết ca kèm được phân công, danh sách học viên, bài tập (gồm URL đề bài PDF) và mã `revision` |
| `/api/people/tutors/me/sessions/:id/checkin` | POST | Gia sư bấm Check-in theo giờ máy chủ `NOW()`, body rỗng |
| `/api/people/tutors/me/sessions/:id/checkout` | POST | Gia sư bấm Check-out theo giờ máy chủ `NOW()`, cập nhật phút công giao khung lịch |
| `/api/people/tutors/me/sessions/:id/log` | PUT | Lưu sổ buổi học, điểm danh, điểm/nhận xét học viên và bài tập kèm tệp đề bài PDF (yêu cầu đã Check-in, kiểm `revision`, ghi audit) |
| `/api/people/tutors/me/requests` | POST | Gửi yêu cầu `nghi_day` (Admin duyệt), `doi_lich` (Giáo vụ duyệt) hoặc `dieu_chinh_cong` (Admin duyệt) |
| `/api/people/tutors/me/availability` (`/:id`) | POST / PUT / DELETE | Tự thêm/sửa/xóa lịch rảnh cá nhân lặp hàng tuần (chống trùng khung giờ, ghi audit) |
| `/api/people/tutors/me/opportunities` (`/:id/apply`) | GET / POST | Xem và ứng tuyển nhu cầu học kèm (`kem_1_1`, `kem_1_2`) phù hợp chuyên môn, khu vực, lịch rảnh; chặn lớp nhóm (`403`) |

### 12.9. Worker gửi email thông báo nghiệp vụ & Báo cáo thống kê xuất CSV/XLSX (23/11/2026)

1. **Worker gửi email thông báo (`EmailWorkerService`, `EmailTemplate`, CLI `educenter:email-worker` & `educenter:email-status`):**
   - Dùng trực tiếp các cột hàng đợi trên `thong_bao` (`co_gui_email`, `so_lan_thu_email`, `trang_thai_email`, `loi_email`, `email_gui_luc`, `email_thu_gan_nhat_luc`, `email_thu_tiep_luc`) kèm chỉ mục cộng thêm `idx_tb_email_queue` (`database/migrations/007_email_queue_index.sql`).
   - Hỗ trợ: nhắc lịch học định kỳ (`nhac_checkin`, khóa chống trùng `reminder:staff:{buoiId}:{vaiTro}` và `reminder:parent:{buoiId}`, mặc định trước 24 giờ theo múi giờ `Asia/Ho_Chi_Minh`), thông báo học phí & xác nhận phiếu thu (`hoa_don`, trigger `payments.sql`), phân công / gỡ phân công ca (`phan_cong`, `go_phan_cong`), xếp lớp học mới (`lop_moi`), kết quả duyệt nghỉ cá nhân / nghỉ cả lớp / điều chỉnh công / ứng tuyển ca (`duyet_don`, `doi_lich`).
   - An toàn đồng thời & retry: claim lô ngắn bằng `SELECT ... FOR UPDATE SKIP LOCKED` + lease 5 phút trên `email_thu_tiep_luc`; chỉ chuyển `da_gui` sau khi SMTP trả `true`; lỗi vĩnh viễn (email sai định dạng, tài khoản khóa/xóa, sai chủ hóa đơn, chứa OTP/mật khẩu) dừng ngay không retry; lỗi SMTP tạm thời backoff lũy tiến (2 → 10 → 30 → 120 → 360 phút, tối đa 5 lần mặc định) và làm sạch mật khẩu/token trước khi lưu `loi_email` và ghi log.
   - API trạng thái hàng đợi: `GET /api/communication/notifications/email-stats` (chỉ Admin).
   - Chưa áp dụng email tự động cho `chot_cong` (lương/công là dữ liệu nhạy cảm chỉ Admin quản trị) và giữ nguyên luồng OTP đồng bộ ở `AuthService::sendOtp`.

2. **Báo cáo thống kê chi tiết & xuất CSV/XLSX (`ReportsService`, `ReportsRepository`, `ReportsValidator`, `SpreadsheetExport`):**
   - Route: `GET /api/reporting/dashboard/reports/meta`, `GET /api/reporting/dashboard/reports/(attendance|revenue|class-performance)`, `GET /api/reporting/dashboard/reports/(attendance|revenue|class-performance)/export?format=csv|xlsx`.
   - Quyền truy cập: `ADMIN` xem và xuất cả 3 báo cáo; `GIAO_VU` (có quyền `BaoCaoThongKe`, tự động khóa theo `coSoId` nếu thuộc cơ sở cụ thể) chỉ xem/xuất `attendance` và `class-performance`, bị chặn `403` trên `revenue`; `GIAO_VIEN`, `GIA_SU`, `TRO_GIANG`, `PHU_HUYNH` bị chặn `403` trên toàn bộ báo cáo.
   - Ba báo cáo dùng dữ liệu DB trực tiếp (không số liệu giả, không suy diễn):
     - **Chuyên cần (`attendance`):** phân tách rõ `co_mat`, `di_tre`, `vang_co_phep`, `vang_khong_phep`, `chua_diem_danh`, `chua_dien_ra` (không tính buổi chưa diễn ra/chưa điểm danh thành vắng); `tyLeChuyenCan = (co_mat + di_tre) / daDiemDanh * 100`.
     - **Doanh thu theo khóa học và cơ sở (`revenue`):** `phaiThu` từ hóa đơn đã phát hành (`nhap`/`huy` bị loại); `thucThuRong = tongThu - tongHoan` chỉ từ `thanh_toan.trang_thai = 'hop_le'`; giao dịch trực tuyến `cho_xac_nhan`/`khoi_tao` chỉ hiển thị tham khảo riêng, không cộng vào thực thu; không tự bịa cơ sở/khóa học khi FK NULL.
     - **Hiệu suất lớp (`class-performance`):** sĩ số đang học / tối đa (`tyLeLapDay`), số buổi đã diễn ra (`da_day`), hủy (`huy`), đổi (`doi`), học bù (`bu`), số buổi có sổ học vụ và tỷ lệ chuyên cần.
   - Xuất file qua backend dùng chung bộ lọc & phân quyền: CSV UTF-8 BOM + CRLF tương thích Excel tiếng Việt; XLSX nhiều sheet bằng `openspout/openspout`; mọi ô chuỗi bắt đầu bằng `=`, `+`, `-`, `@`, `\t`, `\r` đều được tiền tố hóa `'` chống formula injection.

<a id="tu-dien-du-lieu"></a>
## 13. Từ điển dữ liệu toàn bộ 45 bảng

Phần này đối chiếu trực tiếp schema 008: toàn bộ cột, kiểu/nullable/default/generated và PK/FK/UNIQUE/index/CHECK. NULL nghĩa chưa có/không áp dụng theo ngữ cảnh; snapshot và trường legacy giải thích tại mục 6. Khai báo SQL đầy đủ trong source vẫn là căn cứ thực thi. Không sao chép các định nghĩa dưới đây để ALTER DB đang có dữ liệu.

[users](#bang-users) · [role_group](#bang-role-group) · [account](#bang-account) · [function](#bang-function) · [role_group_function](#bang-role-group-function) · [mon_hoc](#bang-mon-hoc) · [cap_lop](#bang-cap-lop) · [khu_vuc](#bang-khu-vuc) · [co_so](#bang-co-so) · [cau_hinh](#bang-cau-hinh) · [nhan_vien](#bang-nhan-vien) · [nhan_su_chuyen_mon](#bang-nhan-su-chuyen-mon) · [hoc_vien](#bang-hoc-vien) · [nhan_su_mon](#bang-nhan-su-mon) · [nhan_su_khu_vuc](#bang-nhan-su-khu-vuc) · [nhan_su_lich_ranh](#bang-nhan-su-lich-ranh) · [yeu_cau_hoc](#bang-yeu-cau-hoc) · [yeu_cau_lich](#bang-yeu-cau-lich) · [de_xuat_nhan_su](#bang-de-xuat-nhan-su) · [khoa_hoc](#bang-khoa-hoc) · [dang_ky_khoa_hoc](#bang-dang-ky-khoa-hoc) · [lich_su_don_gia_gio](#bang-lich-su-don-gia-gio) · [lop_hoc](#bang-lop-hoc) · [lop_hoc_vien](#bang-lop-hoc-vien) · [lich_hoc](#bang-lich-hoc) · [buoi_hoc](#bang-buoi-hoc) · [phan_cong_buoi_hoc](#bang-phan-cong-buoi-hoc) · [dieu_chinh_cong](#bang-dieu-chinh-cong) · [don_xin_nghi](#bang-don-xin-nghi) · [bai_tap](#bang-bai-tap) · [so_theo_doi_buoi_hoc](#bang-so-theo-doi-buoi-hoc) · [ket_qua_hoc_tap](#bang-ket-qua-hoc-tap) · [bang_cong_thang](#bang-bang-cong-thang) · [hoa_don](#bang-hoa-don) · [hoa_don_chi_tiet](#bang-hoa-don-chi-tiet) · [thanh_toan](#bang-thanh-toan) · [thong_bao](#bang-thong-bao) · [audit_log](#bang-audit-log) · [schema_migrations](#bang-schema-migrations) · [yeu_cau_nghi_lop](#bang-yeu-cau-nghi-lop) · [hoc_bu_hoc_vien](#bang-hoc-bu-hoc-vien) · [giao_dich_truc_tuyen](#bang-giao-dich-truc-tuyen) · [su_kien_thanh_toan](#bang-su-kien-thanh-toan) · [de_xuat_tuyen_ca](#bang-de-xuat-tuyen-ca) · [ung_tuyen_ca](#bang-ung-tuyen-ca)

<a id="bang-users"></a>
### 13.1. users

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `user_id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `hoten` | `VARCHAR(150) NOT NULL` |
| `sdt` | `VARCHAR(20) NULL` |
| `email` | `VARCHAR(150) NOT NULL` |
| `ngaysinh` | `DATE NULL` |
| `diachi` | `VARCHAR(255) NULL` |
| `nghe_nghiep` | `VARCHAR(100) NULL` |
| `khu_vuc_id` | `INT UNSIGNED NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `is_deleted` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `updated_at` | `DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (user_id)`
- `UNIQUE KEY uq_users_email (email)`
- `UNIQUE KEY uq_users_sdt (sdt)`

<a id="bang-role-group"></a>
### 13.2. role_group

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `group_id` | `INT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `group_name` | `VARCHAR(100) NOT NULL` |
| `description` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `is_deleted` | `TINYINT(1) NOT NULL DEFAULT 0` |

Khóa và ràng buộc:

- `PRIMARY KEY (group_id)`
- `UNIQUE KEY uq_group_name (group_name)`

<a id="bang-account"></a>
### 13.3. account

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `account_id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `group_id` | `INT UNSIGNED NOT NULL` |
| `username` | `VARCHAR(100) NOT NULL` |
| `password_hash` | `VARCHAR(255) NOT NULL` |
| `status` | `ENUM('active','locked','pending') NOT NULL DEFAULT 'active'` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `is_deleted` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `updated_at` | `DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP` |
| `session_version` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `revoked_tokens_json` | `JSON NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (account_id)`
- `UNIQUE KEY uq_account_user (user_id)`
- `UNIQUE KEY uq_account_username (username)`
- `KEY idx_acc_group (group_id)`
- `CONSTRAINT fk_account_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE`
- `CONSTRAINT fk_account_group FOREIGN KEY (group_id) REFERENCES role_group(group_id)`

<a id="bang-function"></a>
### 13.4. function

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `function_id` | `INT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `name_function` | `VARCHAR(100) NOT NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `is_deleted` | `TINYINT(1) NOT NULL DEFAULT 0` |

Khóa và ràng buộc:

- `PRIMARY KEY (function_id)`
- `UNIQUE KEY uq_func_name (name_function)`

<a id="bang-role-group-function"></a>
### 13.5. role_group_function

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `group_id` | `INT UNSIGNED NOT NULL` |
| `function_id` | `INT UNSIGNED NOT NULL` |
| `add` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `edit` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `delete` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `download` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `view` | `TINYINT(1) NOT NULL DEFAULT 1` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `is_deleted` | `TINYINT(1) NOT NULL DEFAULT 0` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_rgf (group_id, function_id)`
- `CONSTRAINT fk_rgf_group FOREIGN KEY (group_id) REFERENCES role_group(group_id) ON DELETE CASCADE`
- ``CONSTRAINT fk_rgf_function FOREIGN KEY (function_id) REFERENCES `function`(function_id) ON DELETE CASCADE``

<a id="bang-mon-hoc"></a>
### 13.6. mon_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `INT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma` | `VARCHAR(20) NOT NULL` |
| `ten` | `VARCHAR(100) NOT NULL` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_mon_ma (ma)`
- `UNIQUE KEY uq_mon_ten (ten)`

<a id="bang-cap-lop"></a>
### 13.7. cap_lop

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `TINYINT UNSIGNED NOT NULL` |
| `ten` | `VARCHAR(30) NOT NULL` |
| `cap_hoc` | `ENUM('tieu_hoc','thcs','thpt') NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_caplop_ten (ten)`

<a id="bang-khu-vuc"></a>
### 13.8. khu_vuc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `INT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ten` | `VARCHAR(100) NOT NULL` |
| `thanh_pho` | `VARCHAR(100) NOT NULL DEFAULT 'TP. Hồ Chí Minh'` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_kv (ten, thanh_pho)`

<a id="bang-co-so"></a>
### 13.9. co_so

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `INT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_co_so` | `VARCHAR(20) NOT NULL` |
| `ten_co_so` | `VARCHAR(150) NOT NULL` |
| `dia_chi` | `VARCHAR(255) NOT NULL` |
| `so_dien_thoai` | `VARCHAR(20) NULL` |
| `email` | `VARCHAR(150) NULL` |
| `khu_vuc_id` | `INT UNSIGNED NULL` |
| `quan_ly_id` | `BIGINT UNSIGNED NULL` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_coso_ma (ma_co_so)`
- `CONSTRAINT fk_coso_kv FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id) ON DELETE SET NULL`
- `CONSTRAINT fk_coso_ql FOREIGN KEY (quan_ly_id) REFERENCES users(user_id) ON DELETE SET NULL`

<a id="bang-cau-hinh"></a>
### 13.10. cau_hinh

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `khoa` | `VARCHAR(60) NOT NULL` |
| `gia_tri` | `VARCHAR(255) NOT NULL` |
| `mo_ta` | `VARCHAR(255) NULL` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (khoa)`

<a id="bang-nhan-vien"></a>
### 13.11. nhan_vien

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `ma_nv` | `VARCHAR(20) NOT NULL` |
| `chuc_vu` | `VARCHAR(100) NULL` |
| `co_so_id` | `INT UNSIGNED NULL` |
| `ngay_vao_lam` | `DATE NULL` |
| `trang_thai` | `ENUM('dang_lam','nghi_viec') NOT NULL DEFAULT 'dang_lam'` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_nv_user (user_id)`
- `UNIQUE KEY uq_nv_ma (ma_nv)`
- `CONSTRAINT fk_nv_user FOREIGN KEY (user_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_nv_coso FOREIGN KEY (co_so_id) REFERENCES co_so(id) ON DELETE SET NULL`

<a id="bang-nhan-su-chuyen-mon"></a>
### 13.12. nhan_su_chuyen_mon

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `ma_ns` | `VARCHAR(20) NOT NULL` |
| `phan_loai` | `SET('giao_vien','gia_su','tro_giang') NOT NULL DEFAULT 'gia_su'` |
| `gioi_tinh` | `ENUM('nam','nu','khac') NULL` |
| `cccd` | `VARCHAR(20) NULL` |
| `nghe_nghiep` | `ENUM('sinh_vien','giao_vien','cu_nhan','tu_do') NOT NULL DEFAULT 'sinh_vien'` |
| `don_vi_cong_tac` | `VARCHAR(150) NULL` |
| `gioi_thieu` | `TEXT NULL` |
| `kinh_nghiem_nam` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` |
| `hinh_thuc_day` | `SET('online','offline') NOT NULL DEFAULT 'offline'` |
| `don_gia_gio_chuan` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `ngan_hang` | `VARCHAR(100) NULL` |
| `so_tai_khoan` | `VARCHAR(30) NULL` |
| `chu_tai_khoan` | `VARCHAR(150) NULL` |
| `trang_thai` | `ENUM('hoat_dong','tam_nghi','ngung_hop_tac') NOT NULL DEFAULT 'hoat_dong'` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `deleted_at` | `DATETIME NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_ns_user (user_id)`
- `UNIQUE KEY uq_ns_ma (ma_ns)`
- `UNIQUE KEY uq_ns_cccd (cccd)`
- `KEY idx_ns_tt (trang_thai)`
- `CONSTRAINT fk_ns_user FOREIGN KEY (user_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_ns_don_gia CHECK (don_gia_gio_chuan >= 0)`

<a id="bang-hoc-vien"></a>
### 13.13. hoc_vien

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `phu_huynh_user_id` | `BIGINT UNSIGNED NOT NULL` |
| `ma_hv` | `VARCHAR(20) NOT NULL` |
| `ho_ten` | `VARCHAR(150) NOT NULL` |
| `ngay_sinh` | `DATE NULL` |
| `gioi_tinh` | `ENUM('nam','nu','khac') NULL` |
| `truong` | `VARCHAR(150) NULL` |
| `cap_lop_id` | `TINYINT UNSIGNED NULL` |
| `dia_chi` | `VARCHAR(255) NULL` |
| `khu_vuc_id` | `INT UNSIGNED NULL` |
| `ghi_chu` | `TEXT NULL` |
| `trang_thai` | `ENUM('dang_hoc','tam_nghi','hoan_thanh','nghi_han') NOT NULL DEFAULT 'dang_hoc'` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `deleted_at` | `DATETIME NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_hv_ma (ma_hv)`
- `KEY idx_hv_ph (phu_huynh_user_id)`
- `KEY idx_hv_ten (ho_ten)`
- `KEY idx_hv_tt (trang_thai)`
- `CONSTRAINT fk_hv_ph FOREIGN KEY (phu_huynh_user_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_hv_cap FOREIGN KEY (cap_lop_id) REFERENCES cap_lop(id) ON DELETE SET NULL`
- `CONSTRAINT fk_hv_kv FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id) ON DELETE SET NULL`

<a id="bang-nhan-su-mon"></a>
### 13.14. nhan_su_mon

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `mon_hoc_id` | `INT UNSIGNED NOT NULL` |
| `cap_lop_tu` | `TINYINT UNSIGNED NOT NULL` |
| `cap_lop_den` | `TINYINT UNSIGNED NOT NULL` |
| `hoc_phi_buoi_de_xuat` | `DECIMAL(12,0) NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_nsm (nhan_su_id, mon_hoc_id, cap_lop_tu)`
- `KEY idx_nsm_tim (mon_hoc_id, cap_lop_tu, cap_lop_den, hoc_phi_buoi_de_xuat)`
- `CONSTRAINT fk_nsm_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id) ON DELETE CASCADE`
- `CONSTRAINT fk_nsm_mon FOREIGN KEY (mon_hoc_id) REFERENCES mon_hoc(id)`
- `CONSTRAINT fk_nsm_tu FOREIGN KEY (cap_lop_tu) REFERENCES cap_lop(id)`
- `CONSTRAINT fk_nsm_den FOREIGN KEY (cap_lop_den) REFERENCES cap_lop(id)`
- `CONSTRAINT ck_nsm_lop CHECK (cap_lop_tu <= cap_lop_den)`
- `CONSTRAINT ck_nsm_phi CHECK (hoc_phi_buoi_de_xuat >= 0)`

<a id="bang-nhan-su-khu-vuc"></a>
### 13.15. nhan_su_khu_vuc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `khu_vuc_id` | `INT UNSIGNED NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (nhan_su_id, khu_vuc_id)`
- `KEY idx_nskv_kv (khu_vuc_id)`
- `CONSTRAINT fk_nskv_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id) ON DELETE CASCADE`
- `CONSTRAINT fk_nskv_kv FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id)`

<a id="bang-nhan-su-lich-ranh"></a>
### 13.16. nhan_su_lich_ranh

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `thu` | `TINYINT UNSIGNED NOT NULL` |
| `gio_bat_dau` | `TIME NOT NULL` |
| `gio_ket_thuc` | `TIME NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_nslr (nhan_su_id, thu)`
- `CONSTRAINT fk_nslr_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id) ON DELETE CASCADE`
- `CONSTRAINT ck_nslr_thu CHECK (thu BETWEEN 2 AND 8)`
- `CONSTRAINT ck_nslr_gio CHECK (gio_bat_dau < gio_ket_thuc)`

<a id="bang-yeu-cau-hoc"></a>
### 13.17. yeu_cau_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_yc` | `VARCHAR(20) NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NULL` |
| `ho_ten_lien_he` | `VARCHAR(150) NULL` |
| `sdt_lien_he` | `VARCHAR(20) NULL` |
| `email_lien_he` | `VARCHAR(150) NULL` |
| `mon_hoc_id` | `INT UNSIGNED NOT NULL` |
| `cap_lop_id` | `TINYINT UNSIGNED NOT NULL` |
| `loai_lop_mong_muon` | `ENUM('kem_1_1','kem_1_2','nhom') NOT NULL DEFAULT 'kem_1_1'` |
| `co_so_mong_muon_id` | `INT UNSIGNED NULL` |
| `hinh_thuc` | `ENUM('online','offline','ca_hai') NOT NULL DEFAULT 'offline'` |
| `khu_vuc_id` | `INT UNSIGNED NULL` |
| `dia_chi_hoc` | `VARCHAR(255) NULL` |
| `ngan_sach_min` | `DECIMAL(12,0) NULL` |
| `ngan_sach_max` | `DECIMAL(12,0) NULL` |
| `muc_tieu` | `TEXT NULL` |
| `ghi_chu` | `TEXT NULL` |
| `nguon` | `ENUM('website','dien_thoai','truc_tiep','gioi_thieu') NOT NULL DEFAULT 'truc_tiep'` |
| `trang_thai` | `ENUM('moi','dang_tim','da_de_xuat','da_chot','huy') NOT NULL DEFAULT 'moi'` |
| `nhan_vien_id` | `BIGINT UNSIGNED NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `nguoi_gui_id` | `BIGINT UNSIGNED NULL` |
| `don_vi_ngan_sach` | `ENUM('theo_buoi','theo_gio','theo_thang','theo_khoa') NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_yc_gui FOREIGN KEY (nguoi_gui_id) REFERENCES users(user_id)`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_yc_ma (ma_yc)`
- `KEY idx_yc_tt (trang_thai, created_at)`
- `KEY idx_yc_hv (hoc_vien_id)`
- `KEY idx_yc_mon (mon_hoc_id, cap_lop_id)`
- `CONSTRAINT fk_yc_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id) ON DELETE SET NULL`
- `CONSTRAINT fk_yc_mon FOREIGN KEY (mon_hoc_id) REFERENCES mon_hoc(id)`
- `CONSTRAINT fk_yc_cap FOREIGN KEY (cap_lop_id) REFERENCES cap_lop(id)`
- `CONSTRAINT fk_yc_coso FOREIGN KEY (co_so_mong_muon_id) REFERENCES co_so(id) ON DELETE SET NULL`
- `CONSTRAINT fk_yc_kv FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id) ON DELETE SET NULL`
- `CONSTRAINT fk_yc_nv FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)`
- `CONSTRAINT ck_yc_ns CHECK (ngan_sach_min IS NULL OR ngan_sach_max IS NULL OR ngan_sach_min <= ngan_sach_max)`
- `CONSTRAINT ck_yc_ns_duong CHECK ((ngan_sach_min IS NULL OR ngan_sach_min >= 0) AND (ngan_sach_max IS NULL OR ngan_sach_max >= 0))`

<a id="bang-yeu-cau-lich"></a>
### 13.18. yeu_cau_lich

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `yeu_cau_id` | `BIGINT UNSIGNED NOT NULL` |
| `thu` | `TINYINT UNSIGNED NOT NULL` |
| `gio_bat_dau` | `TIME NOT NULL` |
| `gio_ket_thuc` | `TIME NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_ycl (yeu_cau_id)`
- `CONSTRAINT fk_ycl_yc FOREIGN KEY (yeu_cau_id) REFERENCES yeu_cau_hoc(id) ON DELETE CASCADE`
- `CONSTRAINT ck_ycl_thu CHECK (thu BETWEEN 2 AND 8)`
- `CONSTRAINT ck_ycl_gio CHECK (gio_bat_dau < gio_ket_thuc)`

<a id="bang-de-xuat-nhan-su"></a>
### 13.19. de_xuat_nhan_su

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `yeu_cau_id` | `BIGINT UNSIGNED NOT NULL` |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `nhan_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_phi_de_xuat` | `DECIMAL(12,0) NULL` |
| `tt_nhan_su` | `ENUM('cho','dong_y','tu_choi') NOT NULL DEFAULT 'cho'` |
| `tt_phu_huynh` | `ENUM('cho','dong_y','tu_choi') NOT NULL DEFAULT 'cho'` |
| `ghi_chu` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `cach_thu_phi_de_xuat` | `ENUM('theo_buoi','theo_thang','theo_khoa') NULL` |
| `nhan_su_phan_hoi_luc` | `DATETIME NULL` |
| `phu_huynh_phan_hoi_luc` | `DATETIME NULL` |
| `phu_huynh_phan_hoi_boi` | `BIGINT UNSIGNED NULL` |
| `ly_do_tu_choi_nhan_su` | `VARCHAR(255) NULL` |
| `ly_do_tu_choi_phu_huynh` | `VARCHAR(255) NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_dx_ph_phan_hoi FOREIGN KEY (phu_huynh_phan_hoi_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_dx_ly_do CHECK ((ly_do_tu_choi_nhan_su IS NULL OR tt_nhan_su='tu_choi') AND (ly_do_tu_choi_phu_huynh IS NULL OR tt_phu_huynh='tu_choi'))`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_dx (yeu_cau_id, nhan_su_id)`
- `KEY idx_dx_ns (nhan_su_id, tt_nhan_su)`
- `CONSTRAINT fk_dx_yc FOREIGN KEY (yeu_cau_id) REFERENCES yeu_cau_hoc(id) ON DELETE CASCADE`
- `CONSTRAINT fk_dx_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id)`
- `CONSTRAINT fk_dx_nv FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)`
- `CONSTRAINT ck_dx_phi CHECK (hoc_phi_de_xuat IS NULL OR hoc_phi_de_xuat >= 0)`

<a id="bang-khoa-hoc"></a>
### 13.20. khoa_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma` | `VARCHAR(40) NOT NULL` |
| `ten` | `VARCHAR(150) NOT NULL` |
| `mo_ta` | `TEXT NULL` |
| `hoc_phi` | `DECIMAL(12,0) NOT NULL` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_khoa_ma (ma)`
- `CONSTRAINT ck_khoa_phi CHECK (hoc_phi>=0)`

<a id="bang-dang-ky-khoa-hoc"></a>
### 13.21. dang_ky_khoa_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `khoa_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_phi_snapshot` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `trang_thai` | `ENUM('cho_xep_lop','dang_hoc','hoan_thanh','thoi_hoc') NOT NULL DEFAULT 'cho_xep_lop'` |
| `ngay_dang_ky` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_dkk_hv (hoc_vien_id,khoa_hoc_id)`
- `CONSTRAINT fk_dkk_khoa FOREIGN KEY (khoa_hoc_id) REFERENCES khoa_hoc(id)`
- `CONSTRAINT fk_dkk_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT ck_dkk_phi CHECK (hoc_phi_snapshot>=0)`

<a id="bang-lich-su-don-gia-gio"></a>
### 13.22. lich_su_don_gia_gio

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `don_gia_gio` | `DECIMAL(12,0) NOT NULL` |
| `hieu_luc_tu` | `DATETIME(6) NOT NULL` |
| `nguoi_dat_id` | `BIGINT UNSIGNED NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_dgg_hieu_luc (nhan_su_id,hieu_luc_tu)`
- `CONSTRAINT fk_dgg_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id)`
- `CONSTRAINT fk_dgg_admin FOREIGN KEY (nguoi_dat_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_dgg_gia CHECK (don_gia_gio>=0)`

<a id="bang-lop-hoc"></a>
### 13.23. lop_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `khoa_hoc_id` | `BIGINT UNSIGNED NULL` |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_lop` | `VARCHAR(30) NOT NULL` |
| `ten_lop` | `VARCHAR(150) NOT NULL` |
| `loai_lop` | `ENUM('kem_1_1','kem_1_2','nhom') NOT NULL DEFAULT 'kem_1_1'` |
| `de_xuat_id` | `BIGINT UNSIGNED NULL` |
| `mon_hoc_id` | `INT UNSIGNED NOT NULL` |
| `cap_lop_id` | `TINYINT UNSIGNED NOT NULL` |
| `nguoi_day_chinh_id` | `BIGINT UNSIGNED NOT NULL` |
| `co_so_id` | `INT UNSIGNED NULL` |
| `phong_hoc` | `VARCHAR(50) NULL` |
| `hinh_thuc` | `ENUM('online','offline') NOT NULL DEFAULT 'offline'` |
| `dia_diem` | `VARCHAR(255) NULL` |
| `link_hoc` | `VARCHAR(255) NULL` |
| `khu_vuc_id` | `INT UNSIGNED NULL` |
| `si_so_toi_thieu` | `TINYINT UNSIGNED NOT NULL DEFAULT 1` |
| `si_so_toi_da` | `TINYINT UNSIGNED NOT NULL DEFAULT 1` |
| `cach_thu_phi` | `ENUM('theo_buoi','theo_thang','theo_khoa') NOT NULL DEFAULT 'theo_buoi'` |
| `hoc_phi_buoi` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `hoc_phi_khoa` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `muc_tra_chinh` | `DECIMAL(12,0) NOT NULL` |
| `muc_tra_tro_giang` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `cach_tinh_luong` | `ENUM('theo_buoi','theo_gio') NOT NULL DEFAULT 'theo_buoi'` |
| `so_buoi_du_kien` | `SMALLINT UNSIGNED NULL` |
| `ngay_bat_dau` | `DATE NOT NULL` |
| `ngay_ket_thuc` | `DATE NULL` |
| `trang_thai` | `ENUM('sap_bat_dau','dang_hoc','tam_dung','hoan_thanh','huy') NOT NULL DEFAULT 'sap_bat_dau'` |
| `nhan_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `deleted_at` | `DATETIME NULL` |
| `hoc_phi_thang` | `DECIMAL(12,0) NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_lop_khoa FOREIGN KEY (khoa_hoc_id) REFERENCES khoa_hoc(id)`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_lop_ma (ma_lop)`
- `KEY idx_lop_ndc (nguoi_day_chinh_id, trang_thai)`
- `KEY idx_lop_tt (trang_thai)`
- `KEY idx_lop_loai (loai_lop)`
- `CONSTRAINT fk_lop_dx FOREIGN KEY (de_xuat_id) REFERENCES de_xuat_nhan_su(id) ON DELETE SET NULL`
- `CONSTRAINT fk_lop_mon FOREIGN KEY (mon_hoc_id) REFERENCES mon_hoc(id)`
- `CONSTRAINT fk_lop_cap FOREIGN KEY (cap_lop_id) REFERENCES cap_lop(id)`
- `CONSTRAINT fk_lop_ndc FOREIGN KEY (nguoi_day_chinh_id) REFERENCES nhan_su_chuyen_mon(id)`
- `CONSTRAINT fk_lop_coso FOREIGN KEY (co_so_id) REFERENCES co_so(id) ON DELETE SET NULL`
- `CONSTRAINT fk_lop_kv FOREIGN KEY (khu_vuc_id) REFERENCES khu_vuc(id) ON DELETE SET NULL`
- `CONSTRAINT fk_lop_nv FOREIGN KEY (nhan_vien_id) REFERENCES nhan_vien(id)`
- `CONSTRAINT ck_lop_ngay CHECK (ngay_ket_thuc IS NULL OR ngay_ket_thuc >= ngay_bat_dau)`
- `CONSTRAINT ck_lop_phi CHECK (hoc_phi_buoi >= 0 AND hoc_phi_khoa >= 0 AND muc_tra_chinh >= 0 AND muc_tra_tro_giang >= 0)`
- `CONSTRAINT ck_lop_siso CHECK (si_so_toi_da >= si_so_toi_thieu AND si_so_toi_thieu >= 1)`
- `CONSTRAINT ck_lop_phi_thang CHECK (hoc_phi_thang IS NULL OR hoc_phi_thang >= 0)`
- `CONSTRAINT ck_lop_so_buoi CHECK (so_buoi_du_kien IS NULL OR so_buoi_du_kien > 0)`

<a id="bang-lop-hoc-vien"></a>
### 13.24. lop_hoc_vien

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `xep_boi` | `BIGINT UNSIGNED NULL` |
| `xep_luc` | `DATETIME NULL` |
| `dang_ky_khoa_hoc_id` | `BIGINT UNSIGNED NULL` |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `lop_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `ngay_vao` | `DATE NOT NULL` |
| `ngay_roi` | `DATE NULL` |
| `trang_thai` | `ENUM('dang_hoc','tam_nghi','da_roi','cho_xep_lop','hoc_thu') NOT NULL DEFAULT 'dang_hoc'` |
| `created_at` | `DATETIME NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `CONSTRAINT fk_lhv_admin FOREIGN KEY (xep_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_lhv_xep CHECK ((xep_boi IS NULL)=(xep_luc IS NULL))`
- `CONSTRAINT fk_lhv_dkk FOREIGN KEY (dang_ky_khoa_hoc_id) REFERENCES dang_ky_khoa_hoc(id)`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_lhv (lop_id, hoc_vien_id)`
- `KEY idx_lhv_hv (hoc_vien_id)`
- `CONSTRAINT fk_lhv_lop FOREIGN KEY (lop_id) REFERENCES lop_hoc(id)`
- `CONSTRAINT fk_lhv_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT ck_lhv_ngay CHECK (ngay_roi IS NULL OR ngay_roi >= ngay_vao)`

<a id="bang-lich-hoc"></a>
### 13.25. lich_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `lop_id` | `BIGINT UNSIGNED NOT NULL` |
| `thu` | `TINYINT UNSIGNED NOT NULL` |
| `gio_bat_dau` | `TIME NOT NULL` |
| `gio_ket_thuc` | `TIME NOT NULL` |
| `phong_hoc` | `VARCHAR(50) NULL` |
| `hieu_luc_tu` | `DATE NOT NULL` |
| `hieu_luc_den` | `DATE NULL` |
| `is_active` | `TINYINT(1) NOT NULL DEFAULT 1` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_lich (lop_id, thu, gio_bat_dau, hieu_luc_tu)`
- `CONSTRAINT fk_lich_lop FOREIGN KEY (lop_id) REFERENCES lop_hoc(id)`
- `CONSTRAINT ck_lich_thu CHECK (thu BETWEEN 2 AND 8)`
- `CONSTRAINT ck_lich_gio CHECK (gio_bat_dau < gio_ket_thuc)`
- `CONSTRAINT ck_lich_hieu_luc CHECK (hieu_luc_den IS NULL OR hieu_luc_den >= hieu_luc_tu)`

<a id="bang-buoi-hoc"></a>
### 13.26. buoi_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `pham_vi_bu` | `ENUM('ca_lop','ca_nhan') NOT NULL DEFAULT 'ca_lop'` |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `lop_id` | `BIGINT UNSIGNED NOT NULL` |
| `lich_hoc_id` | `BIGINT UNSIGNED NULL` |
| `loai` | `ENUM('thuong','bu') NOT NULL DEFAULT 'thuong'` |
| `buoi_goc_id` | `BIGINT UNSIGNED NULL` |
| `ngay` | `DATE NOT NULL` |
| `gio_bat_dau` | `TIME NOT NULL` |
| `gio_ket_thuc` | `TIME NOT NULL` |
| `phong_hoc` | `VARCHAR(50) NULL` |
| `chu_de_bai_hoc` | `VARCHAR(255) NULL` |
| `noi_dung_bai_hoc` | `TEXT NULL` |
| `file_bai_giang_url` | `VARCHAR(255) NULL` |
| `trang_thai` | `ENUM('du_kien','dang_day','da_day','huy','doi') NOT NULL DEFAULT 'du_kien'` |
| `huy_boi` | `ENUM('trung_tam','giao_vien','gia_su','hoc_vien','khac') NULL` |
| `ly_do_huy_doi` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `nguoi_huy_id` | `BIGINT UNSIGNED NULL` |
| `huy_luc` | `DATETIME NULL` |
| `co_so_id` | `INT UNSIGNED NULL` |

Khóa và ràng buộc:

- `CONSTRAINT ck_buoi_pham_vi CHECK (loai='bu' OR pham_vi_bu='ca_lop')`
- `CONSTRAINT fk_buoi_nguoi_huy FOREIGN KEY (nguoi_huy_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_buoi_huy_meta CHECK ((nguoi_huy_id IS NULL) = (huy_luc IS NULL))`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_buoi (lop_id, ngay, gio_bat_dau)`
- `KEY idx_buoi_ngay (ngay, trang_thai)`
- `KEY idx_buoi_goc (buoi_goc_id)`
- `CONSTRAINT fk_buoi_lop FOREIGN KEY (lop_id) REFERENCES lop_hoc(id)`
- `CONSTRAINT fk_buoi_lich FOREIGN KEY (lich_hoc_id) REFERENCES lich_hoc(id) ON DELETE SET NULL`
- `CONSTRAINT fk_buoi_goc FOREIGN KEY (buoi_goc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT ck_buoi_gio CHECK (gio_bat_dau < gio_ket_thuc)`
- `CONSTRAINT ck_buoi_bu CHECK (loai = 'thuong' OR buoi_goc_id IS NOT NULL)`
- `CONSTRAINT fk_buoi_coso FOREIGN KEY (co_so_id) REFERENCES co_so(id)`
- `KEY idx_buoi_phong (co_so_id, phong_hoc, ngay, trang_thai)`

<a id="bang-phan-cong-buoi-hoc"></a>
### 13.27. phan_cong_buoi_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `vai_tro` | `ENUM('day_chinh','tro_giang') NOT NULL` |
| `trang_thai` | `ENUM('da_phan_cong','da_go','da_day','vang') NOT NULL DEFAULT 'da_phan_cong'` |
| `don_gia` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `bang_cong_id` | `BIGINT UNSIGNED NULL` |
| `phan_cong_boi` | `BIGINT UNSIGNED NULL` |
| `go_boi` | `BIGINT UNSIGNED NULL` |
| `go_luc` | `DATETIME NULL` |
| `ly_do_go` | `VARCHAR(255) NULL` |
| `checkin_luc` | `DATETIME NULL` |
| `checkin_lat` | `DECIMAL(10,7) NULL` |
| `checkin_lng` | `DECIMAL(10,7) NULL` |
| `checkin_tre` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `checkin_ghi_chu` | `VARCHAR(255) NULL` |
| `checkout_luc` | `DATETIME NULL` |
| `so_phut_thuc_te` | `INT GENERATED ALWAYS AS ( IF(checkin_luc IS NULL OR checkout_luc IS NULL, NULL, TIMESTAMPDIFF(MINUTE, checkin_luc, checkout_luc)) ) STORED` |
| `trang_thai_cong` | `ENUM('chua_check','hop_le','cho_duyet','tu_choi') NOT NULL DEFAULT 'chua_check'` |
| `day_chinh_key` | `BIGINT UNSIGNED GENERATED ALWAYS AS ( IF(vai_tro = 'day_chinh' AND trang_thai <> 'da_go', buoi_hoc_id, NULL) ) VIRTUAL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `cach_tinh_luong` | `ENUM('theo_buoi','theo_gio') NULL` |
| `quy_tac_cong` | `TINYINT UNSIGNED NOT NULL DEFAULT 4` |
| `gio_lich_bat_dau` | `DATETIME NULL` |
| `gio_lich_ket_thuc` | `DATETIME NULL` |
| `so_phut_tinh_cong` | `INT GENERATED ALWAYS AS (IF(quy_tac_cong=3,so_phut_thuc_te, IF(checkin_luc IS NULL OR checkout_luc IS NULL OR gio_lich_bat_dau IS NULL OR gio_lich_ket_thuc IS NULL,NULL, GREATEST(0,TIMESTAMPDIFF(MINUTE,GREATEST(checkin_luc,gio_lich_bat_dau),LEAST(checkout_luc,gio_lich_ket_thuc)))))) STORED` |
| `luong_sua_boi` | `BIGINT UNSIGNED NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_pc_buoi_user (buoi_hoc_id, user_id)`
- `UNIQUE KEY uq_pc_day_chinh (day_chinh_key)`
- `KEY idx_pc_user (user_id, trang_thai)`
- `KEY idx_pc_cong (user_id, trang_thai_cong)`
- `CONSTRAINT fk_pc_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_pc_user FOREIGN KEY (user_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_pc_pcb FOREIGN KEY (phan_cong_boi) REFERENCES users(user_id) ON DELETE SET NULL`
- `CONSTRAINT fk_pc_gob FOREIGN KEY (go_boi) REFERENCES users(user_id) ON DELETE SET NULL`
- `CONSTRAINT ck_pc_out CHECK (checkout_luc IS NULL OR (checkin_luc IS NOT NULL AND checkout_luc > checkin_luc))`
- `CONSTRAINT ck_pc_don_gia CHECK (don_gia >= 0)`
- `CONSTRAINT ck_pc_hop_le CHECK (trang_thai_cong <> 'hop_le' OR (checkin_luc IS NOT NULL AND checkout_luc IS NOT NULL))`
- `CONSTRAINT ck_pc_gps CHECK ((checkin_lat IS NULL AND checkin_lng IS NULL) OR (checkin_lat IS NOT NULL AND checkin_lng IS NOT NULL AND checkin_lat BETWEEN -90 AND 90 AND checkin_lng BETWEEN -180 AND 180))`
- `CONSTRAINT fk_pc_luong_sua FOREIGN KEY (luong_sua_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_pc_quy_tac CHECK (quy_tac_cong IN (3,4))`

<a id="bang-dieu-chinh-cong"></a>
### 13.28. dieu_chinh_cong

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `phan_cong_id` | `BIGINT UNSIGNED NOT NULL` |
| `loai` | `ENUM('bo_sung_checkin','sua_gio','huy_cong','tinh_cong') NOT NULL` |
| `checkin_cu` | `DATETIME NULL` |
| `checkout_cu` | `DATETIME NULL` |
| `checkin_moi` | `DATETIME NULL` |
| `checkout_moi` | `DATETIME NULL` |
| `ly_do` | `VARCHAR(255) NOT NULL` |
| `nguoi_yeu_cau_id` | `BIGINT UNSIGNED NOT NULL` |
| `trang_thai` | `ENUM('cho_duyet','da_duyet','tu_choi') NOT NULL DEFAULT 'cho_duyet'` |
| `nguoi_duyet_id` | `BIGINT UNSIGNED NULL` |
| `duyet_luc` | `DATETIME NULL` |
| `ghi_chu_duyet` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_dcc_pc (phan_cong_id)`
- `KEY idx_dcc_tt (trang_thai, created_at)`
- `CONSTRAINT fk_dcc_pc FOREIGN KEY (phan_cong_id) REFERENCES phan_cong_buoi_hoc(id)`
- `CONSTRAINT fk_dcc_yc FOREIGN KEY (nguoi_yeu_cau_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_dcc_duy FOREIGN KEY (nguoi_duyet_id) REFERENCES users(user_id) ON DELETE SET NULL`
- `CONSTRAINT ck_dcc_gio CHECK (checkout_moi IS NULL OR (checkin_moi IS NOT NULL AND checkout_moi > checkin_moi))`

<a id="bang-don-xin-nghi"></a>
### 13.29. don_xin_nghi

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `doi_tuong` | `ENUM('hoc_vien','day_chinh','tro_giang') NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NULL` |
| `nguoi_gui_id` | `BIGINT UNSIGNED NOT NULL` |
| `ly_do` | `VARCHAR(500) NOT NULL` |
| `trang_thai` | `ENUM('cho_duyet','da_duyet','tu_choi','da_huy') NOT NULL DEFAULT 'cho_duyet'` |
| `nguoi_duyet_id` | `BIGINT UNSIGNED NULL` |
| `duyet_luc` | `DATETIME NULL` |
| `ly_do_tu_choi` | `VARCHAR(255) NULL` |
| `buoi_bu_id` | `BIGINT UNSIGNED NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_dxn_buoi (buoi_hoc_id)`
- `KEY idx_dxn_tt (trang_thai, created_at)`
- `CONSTRAINT fk_dxn_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_dxn_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT fk_dxn_gui FOREIGN KEY (nguoi_gui_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_dxn_duy FOREIGN KEY (nguoi_duyet_id) REFERENCES users(user_id) ON DELETE SET NULL`
- `CONSTRAINT fk_dxn_bu FOREIGN KEY (buoi_bu_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT ck_dxn_hv CHECK (doi_tuong <> 'hoc_vien' OR hoc_vien_id IS NOT NULL)`

<a id="bang-bai-tap"></a>
### 13.30. bai_tap

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `tieu_de` | `VARCHAR(255) NOT NULL` |
| `noi_dung` | `TEXT NULL` |
| `file_de_bai_url` | `VARCHAR(255) NULL` |
| `han_nop` | `DATETIME NULL` |
| `nguoi_tao_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_bt_buoi (buoi_hoc_id)`
- `CONSTRAINT fk_bt_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_bt_user FOREIGN KEY (nguoi_tao_id) REFERENCES users(user_id)`

<a id="bang-so-theo-doi-buoi-hoc"></a>
### 13.31. so_theo_doi_buoi_hoc

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `trang_thai_diem_danh` | `ENUM('co_mat','di_tre','vang_co_phep','vang_khong_phep') NOT NULL` |
| `bai_tap_id` | `BIGINT UNSIGNED NULL` |
| `diem_bai_tap_giay` | `DECIMAL(4,2) NULL` |
| `nhan_xet_bai_tap` | `VARCHAR(255) NULL` |
| `muc_tiep_thu` | `TINYINT UNSIGNED NULL` |
| `thai_do` | `ENUM('tot','kha','trung_binh','can_cai_thien') NULL` |
| `nhan_xet_buoi_hoc` | `TEXT NULL` |
| `huong_cai_thien` | `TEXT NULL` |
| `nguoi_nhap_id` | `BIGINT UNSIGNED NOT NULL` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_sotd_buoi_hv (buoi_hoc_id, hoc_vien_id)`
- `KEY idx_sotd_hv (hoc_vien_id)`
- `CONSTRAINT fk_sotd_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_sotd_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT fk_sotd_bt FOREIGN KEY (bai_tap_id) REFERENCES bai_tap(id) ON DELETE SET NULL`
- `CONSTRAINT fk_sotd_user FOREIGN KEY (nguoi_nhap_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_sotd_diem CHECK (diem_bai_tap_giay IS NULL OR (diem_bai_tap_giay >= 0 AND diem_bai_tap_giay <= 10))`
- `CONSTRAINT ck_sotd_tt CHECK (muc_tiep_thu IS NULL OR muc_tiep_thu BETWEEN 1 AND 5)`

<a id="bang-ket-qua-hoc-tap"></a>
### 13.32. ket_qua_hoc_tap

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `lop_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `loai` | `ENUM('kiem_tra','thi_thu','thi_that','khac') NOT NULL DEFAULT 'kiem_tra'` |
| `ten` | `VARCHAR(150) NOT NULL` |
| `diem` | `DECIMAL(5,2) NOT NULL` |
| `diem_toi_da` | `DECIMAL(5,2) NOT NULL DEFAULT 10` |
| `ngay` | `DATE NOT NULL` |
| `nhan_xet` | `VARCHAR(500) NULL` |
| `nguoi_nhap_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `DATETIME NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_kq (hoc_vien_id, ngay)`
- `KEY idx_kq_lop (lop_id)`
- `CONSTRAINT fk_kq_lop FOREIGN KEY (lop_id) REFERENCES lop_hoc(id)`
- `CONSTRAINT fk_kq_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT fk_kq_user FOREIGN KEY (nguoi_nhap_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_kq_diem CHECK (diem >= 0 AND diem <= diem_toi_da)`
- `CONSTRAINT ck_kq_thang_diem CHECK (diem_toi_da > 0)`

<a id="bang-bang-cong-thang"></a>
### 13.33. bang_cong_thang

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `mo_khoa_boi` | `BIGINT UNSIGNED NULL` |
| `mo_khoa_luc` | `DATETIME NULL` |
| `ly_do_mo_khoa` | `VARCHAR(255) NULL` |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `thang` | `TINYINT UNSIGNED NOT NULL` |
| `nam` | `SMALLINT UNSIGNED NOT NULL` |
| `so_buoi` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `tong_phut` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `so_buoi_bu` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `so_buoi_vang` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `so_lan_tre` | `INT UNSIGNED NOT NULL DEFAULT 0` |
| `tong_thu_nhap` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `thuong` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `khau_tru` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `thuc_nhan` | `DECIMAL(12,0) GENERATED ALWAYS AS (tong_thu_nhap + thuong - khau_tru) STORED` |
| `trang_thai` | `ENUM('mo','da_chot','da_tra') NOT NULL DEFAULT 'mo'` |
| `chot_boi` | `BIGINT UNSIGNED NULL` |
| `chot_luc` | `DATETIME NULL` |
| `ngay_tra` | `DATE NULL` |
| `ghi_chu` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `tra_boi` | `BIGINT UNSIGNED NULL` |
| `tra_luc` | `DATETIME NULL` |
| `ma_giao_dich_chi` | `VARCHAR(60) NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_bc_mo FOREIGN KEY (mo_khoa_boi) REFERENCES users(user_id)`
- `CONSTRAINT fk_bc_tra FOREIGN KEY (tra_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_bc_tra_meta CHECK ((tra_boi IS NULL) = (tra_luc IS NULL))`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_bc_thang (user_id, nam, thang)`
- `KEY idx_bc_tt (nam, thang, trang_thai)`
- `CONSTRAINT fk_bct_user FOREIGN KEY (user_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_bct_chot FOREIGN KEY (chot_boi) REFERENCES users(user_id) ON DELETE SET NULL`
- `CONSTRAINT ck_bct_thang CHECK (thang BETWEEN 1 AND 12)`
- `CONSTRAINT ck_bc_tien CHECK (tong_thu_nhap >= 0 AND thuong >= 0 AND khau_tru >= 0)`

<a id="bang-hoa-don"></a>
### 13.34. hoa_don

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `dang_ky_khoa_hoc_id` | `BIGINT UNSIGNED NULL` |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_hd` | `VARCHAR(30) NOT NULL` |
| `lop_hoc_vien_id` | `BIGINT UNSIGNED NULL` |
| `thang` | `TINYINT UNSIGNED NULL` |
| `nam` | `SMALLINT UNSIGNED NULL` |
| `tong_tien` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `giam_gia` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `phai_thu` | `DECIMAL(12,0) GENERATED ALWAYS AS (tong_tien - giam_gia) STORED` |
| `da_thu` | `DECIMAL(12,0) NOT NULL DEFAULT 0` |
| `trang_thai` | `ENUM('nhap','chua_thanh_toan','mot_phan','da_thanh_toan','huy') NOT NULL DEFAULT 'nhap'` |
| `han_thanh_toan` | `DATE NULL` |
| `nguoi_lap_id` | `BIGINT UNSIGNED NOT NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `phat_hanh_luc` | `DATETIME NULL` |
| `phat_hanh_boi` | `BIGINT UNSIGNED NULL` |
| `huy_luc` | `DATETIME NULL` |
| `huy_boi` | `BIGINT UNSIGNED NULL` |
| `ly_do_huy` | `VARCHAR(255) NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_hd_dkk FOREIGN KEY (dang_ky_khoa_hoc_id) REFERENCES dang_ky_khoa_hoc(id)`
- `UNIQUE KEY uq_hd_dkk (dang_ky_khoa_hoc_id)`
- `CONSTRAINT ck_hd_nguon CHECK ((dang_ky_khoa_hoc_id IS NOT NULL AND lop_hoc_vien_id IS NULL AND thang IS NULL AND nam IS NULL) OR (dang_ky_khoa_hoc_id IS NULL AND lop_hoc_vien_id IS NOT NULL AND thang IS NOT NULL AND nam IS NOT NULL))`
- `CONSTRAINT fk_hd_phat_hanh FOREIGN KEY (phat_hanh_boi) REFERENCES users(user_id)`
- `CONSTRAINT fk_hd_huy FOREIGN KEY (huy_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_hd_phat_hanh_meta CHECK ((phat_hanh_luc IS NULL) = (phat_hanh_boi IS NULL))`
- `CONSTRAINT ck_hd_huy_meta CHECK ((huy_luc IS NULL AND huy_boi IS NULL AND ly_do_huy IS NULL) OR (huy_luc IS NOT NULL AND huy_boi IS NOT NULL AND ly_do_huy IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_huy))>0))`
- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_hd_ma (ma_hd)`
- `UNIQUE KEY uq_hd_ky (lop_hoc_vien_id, nam, thang)`
- `KEY idx_hd_tt (trang_thai, han_thanh_toan)`
- `CONSTRAINT fk_hd_lhv FOREIGN KEY (lop_hoc_vien_id) REFERENCES lop_hoc_vien(id)`
- `CONSTRAINT fk_hd_user FOREIGN KEY (nguoi_lap_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_hd_tien CHECK (tong_tien >= 0 AND giam_gia >= 0 AND giam_gia <= tong_tien AND da_thu >= 0)`
- `CONSTRAINT ck_hd_thang CHECK (thang BETWEEN 1 AND 12)`
- `CONSTRAINT ck_hd_so_du CHECK (da_thu <= phai_thu)`
- `KEY idx_hd_phat_hanh (phat_hanh_luc, trang_thai)`
- `KEY idx_hd_created (created_at, trang_thai)`

<a id="bang-hoa-don-chi-tiet"></a>
### 13.35. hoa_don_chi_tiet

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `hoa_don_id` | `BIGINT UNSIGNED NOT NULL` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NULL` |
| `loai_khoan` | `ENUM('buoi_hoc','khoa_hoc','thang_co_dinh','phu_phi') NOT NULL DEFAULT 'buoi_hoc'` |
| `mo_ta` | `VARCHAR(255) NULL` |
| `don_gia` | `DECIMAL(12,0) NOT NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_hdct_hd (hoa_don_id)`
- `CONSTRAINT fk_hdct_hd FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id) ON DELETE CASCADE`
- `CONSTRAINT fk_hdct_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT ck_hdct_gia CHECK (don_gia >= 0)`
- `CONSTRAINT ck_hdct_buoi CHECK (loai_khoan <> 'buoi_hoc' OR buoi_hoc_id IS NOT NULL)`

<a id="bang-thanh-toan"></a>
### 13.36. thanh_toan

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `hoa_don_id` | `BIGINT UNSIGNED NOT NULL` |
| `loai` | `ENUM('thu','hoan') NOT NULL DEFAULT 'thu'` |
| `so_tien` | `DECIMAL(12,0) NOT NULL` |
| `phuong_thuc` | `ENUM('tien_mat','chuyen_khoan','vi_dien_tu','the') NOT NULL` |
| `ma_giao_dich` | `VARCHAR(60) NULL` |
| `ngay_thanh_toan` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `nguoi_thu_id` | `BIGINT UNSIGNED NOT NULL` |
| `trang_thai` | `ENUM('hop_le','da_huy') NOT NULL DEFAULT 'hop_le'` |
| `ghi_chu` | `VARCHAR(255) NULL` |
| `huy_luc` | `DATETIME NULL` |
| `huy_boi` | `BIGINT UNSIGNED NULL` |
| `ly_do_huy` | `VARCHAR(255) NULL` |

Khóa và ràng buộc:

- `CONSTRAINT fk_tt_huy FOREIGN KEY (huy_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_tt_huy_meta CHECK ((huy_luc IS NULL AND huy_boi IS NULL AND ly_do_huy IS NULL) OR (huy_luc IS NOT NULL AND huy_boi IS NOT NULL AND ly_do_huy IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_huy))>0))`
- `PRIMARY KEY (id)`
- `KEY idx_tt_hd (hoa_don_id)`
- `KEY idx_tt_ngay (ngay_thanh_toan)`
- `CONSTRAINT fk_tt_hd FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id)`
- `CONSTRAINT fk_tt_user FOREIGN KEY (nguoi_thu_id) REFERENCES users(user_id)`
- `CONSTRAINT ck_tt_tien CHECK (so_tien > 0)`
- `KEY idx_tt_tt_ngay (trang_thai, ngay_thanh_toan)`

<a id="bang-thong-bao"></a>
### 13.37. thong_bao

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `loai` | `ENUM('phan_cong','go_phan_cong','lop_moi','doi_lich','nhac_checkin','don_nghi','duyet_don', 'nhan_xet','hoa_don','chot_cong','de_xuat','he_thong') NOT NULL` |
| `tieu_de` | `VARCHAR(255) NOT NULL` |
| `noi_dung` | `VARCHAR(1000) NULL` |
| `doi_tuong_loai` | `VARCHAR(30) NULL` |
| `doi_tuong_id` | `BIGINT UNSIGNED NULL` |
| `khoa_chong_trung` | `VARCHAR(100) NULL` |
| `da_doc` | `TINYINT(1) GENERATED ALWAYS AS (doc_luc IS NOT NULL) VIRTUAL` |
| `doc_luc` | `DATETIME NULL` |
| `co_gui_email` | `TINYINT(1) NOT NULL DEFAULT 0` |
| `so_lan_thu_email` | `TINYINT UNSIGNED NOT NULL DEFAULT 0` |
| `trang_thai_email` | `ENUM('chua_gui','da_gui','loi') NOT NULL DEFAULT 'chua_gui'` |
| `loi_email` | `VARCHAR(255) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `email_gui_luc` | `DATETIME NULL` |
| `email_thu_gan_nhat_luc` | `DATETIME NULL` |
| `email_thu_tiep_luc` | `DATETIME NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_tb_chong_trung (user_id, khoa_chong_trung)`
- `KEY idx_tb_user (user_id, da_doc, created_at)`
- `CONSTRAINT fk_tb_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE`
- `KEY idx_tb_email_queue (co_gui_email, trang_thai_email, email_thu_tiep_luc)`

<a id="bang-audit-log"></a>
### 13.38. audit_log

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `user_id` | `BIGINT UNSIGNED NULL` |
| `hanh_dong` | `ENUM('them','sua','xoa','dang_nhap','chot_cong','mo_khoa_cong','duyet','khac') NOT NULL` |
| `bang` | `VARCHAR(60) NOT NULL` |
| `ban_ghi_id` | `BIGINT UNSIGNED NULL` |
| `du_lieu_cu` | `JSON NULL` |
| `du_lieu_moi` | `JSON NULL` |
| `ip` | `VARCHAR(45) NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `KEY idx_al_bang (bang, ban_ghi_id)`
- `KEY idx_al_user (user_id, created_at)`
- `CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL`
- `KEY idx_al_bang_hd (bang, ban_ghi_id, hanh_dong, id)`

<a id="bang-schema-migrations"></a>
### 13.39. schema_migrations

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `version` | `VARCHAR(80) NOT NULL PRIMARY KEY` |
| `status` | `ENUM('applying','applied') NOT NULL` |
| `applied_at` | `DATETIME NULL` |

Khóa/ràng buộc được khai báo trực tiếp trong cột ở trên.

<a id="bang-yeu-cau-nghi-lop"></a>
### 13.40. yeu_cau_nghi_lop

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `nguoi_gui_id` | `BIGINT UNSIGNED NOT NULL` |
| `ly_do` | `VARCHAR(500) NOT NULL` |
| `trang_thai` | `ENUM('cho_duyet','da_duyet','tu_choi') NOT NULL DEFAULT 'cho_duyet'` |
| `nguoi_duyet_id` | `BIGINT UNSIGNED NULL` |
| `duyet_luc` | `DATETIME NULL` |
| `ghi_chu` | `VARCHAR(500) NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `CONSTRAINT fk_nl_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_nl_gui FOREIGN KEY (nguoi_gui_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_nl_duyet FOREIGN KEY (nguoi_duyet_id) REFERENCES users(user_id)`

<a id="bang-hoc-bu-hoc-vien"></a>
### 13.41. hoc_bu_hoc_vien

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `buoi_bu_id` | `BIGINT UNSIGNED NOT NULL` |
| `hoc_vien_id` | `BIGINT UNSIGNED NOT NULL` |
| `don_xin_nghi_id` | `BIGINT UNSIGNED NULL` |
| `xep_boi` | `BIGINT UNSIGNED NOT NULL` |
| `ghi_chu` | `VARCHAR(500) NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_hb_buoi_hv (buoi_bu_id,hoc_vien_id)`
- `CONSTRAINT fk_hb_buoi FOREIGN KEY (buoi_bu_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_hb_hv FOREIGN KEY (hoc_vien_id) REFERENCES hoc_vien(id)`
- `CONSTRAINT fk_hb_don FOREIGN KEY (don_xin_nghi_id) REFERENCES don_xin_nghi(id)`
- `CONSTRAINT fk_hb_xep FOREIGN KEY (xep_boi) REFERENCES users(user_id)`

<a id="bang-giao-dich-truc-tuyen"></a>
### 13.42. giao_dich_truc_tuyen

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_yeu_cau` | `VARCHAR(64) COLLATE utf8mb4_bin NOT NULL` |
| `hoa_don_id` | `BIGINT UNSIGNED NOT NULL` |
| `phu_huynh_id` | `BIGINT UNSIGNED NOT NULL` |
| `nha_cung_cap` | `VARCHAR(40) COLLATE utf8mb4_bin NOT NULL` |
| `ma_giao_dich_cong` | `VARCHAR(120) COLLATE utf8mb4_bin NULL` |
| `so_tien` | `DECIMAL(12,0) NOT NULL` |
| `tien_te` | `VARCHAR(3) NOT NULL DEFAULT 'VND'` |
| `trang_thai` | `ENUM('khoi_tao','cho_xac_nhan','thanh_cong','that_bai','het_han','huy') NOT NULL DEFAULT 'khoi_tao'` |
| `thanh_toan_id` | `BIGINT UNSIGNED NULL` |
| `xac_nhan_boi` | `BIGINT UNSIGNED NULL` |
| `xac_nhan_luc` | `DATETIME NULL` |
| `het_han_luc` | `DATETIME NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |
| `metadata_json` | `JSON NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_gd_yeu_cau (ma_yeu_cau)`
- `UNIQUE KEY uq_gd_cong (nha_cung_cap,ma_giao_dich_cong)`
- `UNIQUE KEY uq_gd_phieu (thanh_toan_id)`
- `UNIQUE KEY uq_gd_id_cong (id,nha_cung_cap)`
- `KEY idx_gd_hd (hoa_don_id,trang_thai)`
- `KEY idx_gd_ph (phu_huynh_id,created_at)`
- `KEY idx_gd_han (trang_thai,het_han_luc)`
- `CONSTRAINT fk_gd_hd FOREIGN KEY (hoa_don_id) REFERENCES hoa_don(id)`
- `CONSTRAINT fk_gd_ph FOREIGN KEY (phu_huynh_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_gd_phieu FOREIGN KEY (thanh_toan_id) REFERENCES thanh_toan(id)`
- `CONSTRAINT fk_gd_admin FOREIGN KEY (xac_nhan_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_gd_tien CHECK (so_tien>0 AND tien_te='VND')`
- `CONSTRAINT ck_gd_xac_nhan CHECK ( (trang_thai='thanh_cong' AND thanh_toan_id IS NOT NULL AND xac_nhan_boi IS NOT NULL AND xac_nhan_luc IS NOT NULL) OR (trang_thai<>'thanh_cong' AND thanh_toan_id IS NULL AND xac_nhan_boi IS NULL AND xac_nhan_luc IS NULL))`
- `CONSTRAINT ck_gd_ma CHECK (CHAR_LENGTH(TRIM(ma_yeu_cau))>0 AND CHAR_LENGTH(TRIM(nha_cung_cap))>0)`

<a id="bang-su-kien-thanh-toan"></a>
### 13.43. su_kien_thanh_toan

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `giao_dich_id` | `BIGINT UNSIGNED NOT NULL` |
| `nha_cung_cap` | `VARCHAR(40) COLLATE utf8mb4_bin NOT NULL` |
| `ma_su_kien` | `VARCHAR(120) COLLATE utf8mb4_bin NOT NULL` |
| `payload_sha256` | `VARCHAR(64) NOT NULL` |
| `trang_thai` | `ENUM('cho_xu_ly','da_xu_ly','bo_qua','loi') NOT NULL DEFAULT 'cho_xu_ly'` |
| `loi` | `VARCHAR(255) NULL` |
| `nhan_luc` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `xu_ly_luc` | `DATETIME NULL` |

Khóa và ràng buộc:

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_sk_cong (nha_cung_cap,ma_su_kien)`
- `KEY idx_sk_hang_doi (trang_thai,nhan_luc)`
- `CONSTRAINT fk_sk_gd FOREIGN KEY (giao_dich_id,nha_cung_cap) REFERENCES giao_dich_truc_tuyen(id,nha_cung_cap)`
- `CONSTRAINT ck_sk_hash CHECK (REGEXP_LIKE(payload_sha256,'^[a-fA-F0-9]{64}$','c'))`
- `CONSTRAINT ck_sk_xu_ly CHECK ((trang_thai='cho_xu_ly' AND xu_ly_luc IS NULL) OR (trang_thai<>'cho_xu_ly' AND xu_ly_luc IS NOT NULL))`

<a id="bang-de-xuat-tuyen-ca"></a>
### 13.44. de_xuat_tuyen_ca

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `ma_de_xuat` | `VARCHAR(30) NOT NULL` |
| `buoi_hoc_id` | `BIGINT UNSIGNED NOT NULL` |
| `vai_tro` | `ENUM('day_chinh','tro_giang') NOT NULL` |
| `so_luong` | `TINYINT UNSIGNED NOT NULL DEFAULT 1` |
| `yeu_cau` | `VARCHAR(500) NULL` |
| `trang_thai` | `ENUM('dang_mo','da_du_nguoi','da_dong') NOT NULL DEFAULT 'dang_mo'` |
| `nguoi_tao_id` | `BIGINT UNSIGNED NOT NULL` |
| `dong_boi` | `BIGINT UNSIGNED NULL` |
| `dong_luc` | `DATETIME NULL` |
| `mo_key` | `VARCHAR(40) GENERATED ALWAYS AS (IF(trang_thai='dang_mo',CONCAT(buoi_hoc_id,':',vai_tro),NULL)) VIRTUAL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_dxtc_ma (ma_de_xuat)`
- `UNIQUE KEY uq_dxtc_mo (mo_key)`
- `KEY idx_dxtc_buoi (buoi_hoc_id,vai_tro,trang_thai)`
- `KEY idx_dxtc_tt (trang_thai,created_at)`
- `CONSTRAINT fk_dxtc_buoi FOREIGN KEY (buoi_hoc_id) REFERENCES buoi_hoc(id)`
- `CONSTRAINT fk_dxtc_tao FOREIGN KEY (nguoi_tao_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_dxtc_dong FOREIGN KEY (dong_boi) REFERENCES users(user_id)`
- `CONSTRAINT ck_dxtc_sl CHECK (so_luong>=1 AND (vai_tro<>'day_chinh' OR so_luong=1))`
- `CONSTRAINT ck_dxtc_dong CHECK ((dong_boi IS NULL)=(dong_luc IS NULL))`

<a id="bang-ung-tuyen-ca"></a>
### 13.45. ung_tuyen_ca

| Cột | Kiểu và quy định SQL |
| --- | --- |
| `id` | `BIGINT UNSIGNED NOT NULL AUTO_INCREMENT` |
| `de_xuat_id` | `BIGINT UNSIGNED NOT NULL` |
| `nhan_su_id` | `BIGINT UNSIGNED NOT NULL` |
| `user_id` | `BIGINT UNSIGNED NOT NULL` |
| `ghi_chu` | `VARCHAR(500) NULL` |
| `trang_thai` | `ENUM('cho_duyet','da_duyet','tu_choi','da_huy') NOT NULL DEFAULT 'cho_duyet'` |
| `nguoi_duyet_id` | `BIGINT UNSIGNED NULL` |
| `duyet_luc` | `DATETIME NULL` |
| `ly_do_tu_choi` | `VARCHAR(255) NULL` |
| `phan_cong_id` | `BIGINT UNSIGNED NULL` |
| `created_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` |
| `updated_at` | `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` |

Khóa và ràng buộc

- `PRIMARY KEY (id)`
- `UNIQUE KEY uq_utc_dx_ns (de_xuat_id,nhan_su_id)`
- `UNIQUE KEY uq_utc_dx_user (de_xuat_id,user_id)`
- `KEY idx_utc_user (user_id,trang_thai,created_at)`
- `KEY idx_utc_dx (de_xuat_id,trang_thai,created_at)`
- `CONSTRAINT fk_utc_dx FOREIGN KEY (de_xuat_id) REFERENCES de_xuat_tuyen_ca(id)`
- `CONSTRAINT fk_utc_ns FOREIGN KEY (nhan_su_id) REFERENCES nhan_su_chuyen_mon(id)`
- `CONSTRAINT fk_utc_user FOREIGN KEY (user_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_utc_duyet FOREIGN KEY (nguoi_duyet_id) REFERENCES users(user_id)`
- `CONSTRAINT fk_utc_pc FOREIGN KEY (phan_cong_id) REFERENCES phan_cong_buoi_hoc(id)`
- `CONSTRAINT ck_utc_duyet CHECK ( (trang_thai IN ('da_duyet','tu_choi') AND nguoi_duyet_id IS NOT NULL AND duyet_luc IS NOT NULL) OR (trang_thai IN ('cho_duyet','da_huy') AND nguoi_duyet_id IS NULL AND duyet_luc IS NULL))`
- `CONSTRAINT ck_utc_tuchoi CHECK (ly_do_tu_choi IS NULL OR trang_thai='tu_choi')`
- `CONSTRAINT ck_utc_pc CHECK ((trang_thai='da_duyet' AND phan_cong_id IS NOT NULL) OR (trang_thai<>'da_duyet' AND phan_cong_id IS NULL))`

<a id="routine-trigger"></a>
## 14. Danh mục routine và trigger

### 14.1. Function và procedure

Helper được trigger gọi trong transaction hiện tại. Các procedure quản lý transaction riêng đã nêu tại mục 6.2 cần gọi độc lập, không lồng vào transaction service. Chữ ký dưới đây lấy từ source; tham số actor luôn phải do BE xác thực.

| Routine và chữ ký | Vai trò | Nguồn |
| --- | --- | --- |
| `fn_trung_lich(p_user BIGINT UNSIGNED,p_buoi BIGINT UNSIGNED,p_loai_tru BIGINT UNSIGNED) RETURNS TINYINT READS SQL DATA NOT DETERMINISTIC` | Kiểm tra chồng lịch nhân sự, loại ca được gỡ/buổi hủy hoặc dời. | [routines/functions.sql](../database/routines/functions.sql) |
| `fn_tien_cong(p_cach VARCHAR(20),p_don_gia DECIMAL(12,0),p_so_phut INT) RETURNS DECIMAL(14,0) DETERMINISTIC NO SQL` | Tính/làm tròn VND theo snapshot; giữ hỗ trợ theo_buoi cho lịch sử, ca mới theo_gio. | [routines/functions.sql](../database/routines/functions.sql) |
| `sp_kiem_tra_si_so(IN p_lop BIGINT UNSIGNED,IN p_tt VARCHAR(30),IN p_exclude BIGINT UNSIGNED)` | Khóa lớp và kiểm tra sĩ số khi ghi danh. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_kiem_tra_buoi(IN p_id BIGINT UNSIGNED,IN p_lop BIGINT UNSIGNED, IN p_lich BIGINT UNSIGNED,IN p_loai VARCHAR(20),IN p_goc BIGINT UNSIGNED, IN p_ngay DATE,IN p_bd TIME,IN p_kt TIME,IN p_coso INT UNSIGNED,IN p_phong VARCHAR(50),IN p_tt VARCHAR(20),IN p_pham_vi VARCHAR(20))` | Khớp lịch tuần/lớp, buổi gốc/phạm vi bù, phòng và lịch người dạy. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_kiem_tra_hoc_vu(IN p_buoi BIGINT UNSIGNED,IN p_hv BIGINT UNSIGNED,IN p_bt BIGINT UNSIGNED)` | Học viên thuộc lớp/ngày, đúng danh sách bù cá nhân và bài tập cùng lớp. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_kiem_tra_don_nghi(IN p_buoi BIGINT UNSIGNED,IN p_doi_tuong VARCHAR(20),IN p_hv BIGINT UNSIGNED,IN p_bu BIGINT UNSIGNED)` | Đối tượng nghỉ và liên kết buổi bù đúng buổi gốc. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_kiem_tra_khoan_thu(IN p_hd BIGINT UNSIGNED,IN p_buoi BIGINT UNSIGNED)` | Chi tiết thu phù hợp nguồn hóa đơn/khóa hoặc lớp legacy. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_kiem_tra_thanh_toan(IN p_hd BIGINT UNSIGNED,IN p_delta DECIMAL(12,0))` | Khóa hóa đơn, kiểm số dư sau biến động thu/hoàn/hủy. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `sp_cap_nhat_so_du(IN p_hd BIGINT UNSIGNED)` | Tổng hợp thu trừ hoàn hợp lệ, cập nhật số dư/trạng thái hóa đơn. | [routines/helpers.sql](../database/routines/helpers.sql) |
| `fn_la_admin(p_user BIGINT UNSIGNED) RETURNS TINYINT READS SQL DATA NOT DETERMINISTIC` | Kiểm tra account/user/group Admin active. | [routines/business_rules.sql](../database/routines/business_rules.sql) |
| `fn_la_giao_vu(p_user BIGINT UNSIGNED) RETURNS TINYINT READS SQL DATA NOT DETERMINISTIC` | Kiểm tra giáo vụ/Admin active cho nghiệp vụ được giao. | [routines/business_rules.sql](../database/routines/business_rules.sql) |
| `sp_dat_don_gia_gio(IN p_nhan_su BIGINT UNSIGNED,IN p_gia DECIMAL(12,0),IN p_admin BIGINT UNSIGNED)` | Admin đổi giá từ hiện tại, giữ lịch sử/ca đã bắt đầu, cập nhật ca tương lai. | [routines/business_rules.sql](../database/routines/business_rules.sql) |
| `sp_kiem_tra_dang_ky_khoa(IN p_dkk BIGINT UNSIGNED,IN p_lop BIGINT UNSIGNED,IN p_hv BIGINT UNSIGNED)` | Ghi danh đúng khóa và học viên, không kiểm tra đã đóng tiền. | [routines/business_rules.sql](../database/routines/business_rules.sql) |
| `sp_kiem_tra_hoc_bu_ca_nhan(IN p_bu BIGINT UNSIGNED,IN p_hv BIGINT UNSIGNED,IN p_don BIGINT UNSIGNED,IN p_actor BIGINT UNSIGNED)` | Đúng học viên/lớp, giáo vụ xếp; đơn nghỉ tùy chọn nếu có phải khớp. | [routines/business_rules.sql](../database/routines/business_rules.sql) |
| `fn_phu_huynh_hoa_don(p_hd BIGINT UNSIGNED) RETURNS BIGINT UNSIGNED READS SQL DATA NOT DETERMINISTIC` | Suy phụ huynh hiện tại từ hóa đơn khóa hoặc ghi danh legacy. | [routines/payments.sql](../database/routines/payments.sql) |
| `sp_kiem_tra_giao_dich(IN p_hd BIGINT UNSIGNED,IN p_ph BIGINT UNSIGNED,IN p_tien DECIMAL(12,0))` | Đúng phụ huynh active, hóa đơn đã phát hành và số dư/VND. | [routines/payments.sql](../database/routines/payments.sql) |
| `sp_xac_nhan_giao_dich(IN p_gd BIGINT UNSIGNED,IN p_admin BIGINT UNSIGNED)` | Admin đối soát, transaction khóa hóa đơn→giao dịch, một phiếu thu, audit; gọi lặp an toàn. | [routines/payments.sql](../database/routines/payments.sql) |
| `sp_sinh_buoi_hoc(IN p_lop_id BIGINT UNSIGNED,IN p_tu DATE,IN p_den DATE)` | Sinh từ lịch tuần trong khoảng ngày và hiệu lực lớp, gán phân công/snapshot giá giờ. | [routines/procedures.sql](../database/routines/procedures.sql) |
| `sp_chot_cong(IN p_user BIGINT UNSIGNED,IN p_thang TINYINT,IN p_nam SMALLINT,IN p_nguoi_chot BIGINT UNSIGNED)` | Admin kiểm ngoại lệ, tổng hợp phút/tiền và khóa công kỳ. | [routines/procedures.sql](../database/routines/procedures.sql) |
| `sp_mo_khoa_cong(IN p_id BIGINT UNSIGNED,IN p_admin BIGINT UNSIGNED,IN p_ly_do VARCHAR(255))` | Admin mở kỳ đã chốt chưa trả, bắt buộc lý do/audit. | [routines/procedures.sql](../database/routines/procedures.sql) |

### 14.2. Trigger

BI/BU/BD tương ứng BEFORE INSERT/UPDATE/DELETE; AI/AU tương ứng AFTER INSERT/UPDATE. Mỗi dòng là một trigger thực, không phải một API độc lập. Nhóm timekeeping/payroll bảo vệ công; scheduling/classes bảo vệ lịch/sĩ số; academic bảo vệ học vụ; tuition/payments bảo vệ chứng từ; business_rules thực thi các quyết định004.

| Trigger | Thời điểm | Bảng | Nguồn |
| --- | --- | --- | --- |
| `trg_pc_bi` | BEFORE INSERT | `phan_cong_buoi_hoc` | [triggers/timekeeping.sql](../database/triggers/timekeeping.sql) |
| `trg_pc_bu` | BEFORE UPDATE | `phan_cong_buoi_hoc` | [triggers/timekeeping.sql](../database/triggers/timekeeping.sql) |
| `trg_pc_bd` | BEFORE DELETE | `phan_cong_buoi_hoc` | [triggers/timekeeping.sql](../database/triggers/timekeeping.sql) |
| `trg_dcc_bi` | BEFORE INSERT | `dieu_chinh_cong` | [triggers/timekeeping.sql](../database/triggers/timekeeping.sql) |
| `trg_dcc_bu` | BEFORE UPDATE | `dieu_chinh_cong` | [triggers/timekeeping.sql](../database/triggers/timekeeping.sql) |
| `trg_lhv_bi` | BEFORE INSERT | `lop_hoc_vien` | [triggers/classes.sql](../database/triggers/classes.sql) |
| `trg_lhv_bu` | BEFORE UPDATE | `lop_hoc_vien` | [triggers/classes.sql](../database/triggers/classes.sql) |
| `trg_lop_bu` | BEFORE UPDATE | `lop_hoc` | [triggers/classes.sql](../database/triggers/classes.sql) |
| `trg_buoi_bi` | BEFORE INSERT | `buoi_hoc` | [triggers/scheduling.sql](../database/triggers/scheduling.sql) |
| `trg_buoi_bu` | BEFORE UPDATE | `buoi_hoc` | [triggers/scheduling.sql](../database/triggers/scheduling.sql) |
| `trg_sotd_bi` | BEFORE INSERT | `so_theo_doi_buoi_hoc` | [triggers/academic.sql](../database/triggers/academic.sql) |
| `trg_sotd_bu` | BEFORE UPDATE | `so_theo_doi_buoi_hoc` | [triggers/academic.sql](../database/triggers/academic.sql) |
| `trg_dxn_bi` | BEFORE INSERT | `don_xin_nghi` | [triggers/academic.sql](../database/triggers/academic.sql) |
| `trg_dxn_bu` | BEFORE UPDATE | `don_xin_nghi` | [triggers/academic.sql](../database/triggers/academic.sql) |
| `trg_tt_bi` | BEFORE INSERT | `thanh_toan` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_tt_bu` | BEFORE UPDATE | `thanh_toan` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_tt_ai` | AFTER INSERT | `thanh_toan` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_tt_au` | AFTER UPDATE | `thanh_toan` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_tt_bd` | BEFORE DELETE | `thanh_toan` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_hd_bu` | BEFORE UPDATE | `hoa_don` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_hd_bi` | BEFORE INSERT | `hoa_don` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_hdct_bi` | BEFORE INSERT | `hoa_don_chi_tiet` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_hdct_bu` | BEFORE UPDATE | `hoa_don_chi_tiet` | [triggers/tuition.sql](../database/triggers/tuition.sql) |
| `trg_bc_bi` | BEFORE INSERT | `bang_cong_thang` | [triggers/payroll.sql](../database/triggers/payroll.sql) |
| `trg_bc_bu` | BEFORE UPDATE | `bang_cong_thang` | [triggers/payroll.sql](../database/triggers/payroll.sql) |
| `trg_dkk_bi` | BEFORE INSERT | `dang_ky_khoa_hoc` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_dkk_bu` | BEFORE UPDATE | `dang_ky_khoa_hoc` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_lop_khoa_bi` | BEFORE INSERT | `lop_hoc` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_lop_khoa_bu` | BEFORE UPDATE | `lop_hoc` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_lhv_khoa_bi` | BEFORE INSERT | `lop_hoc_vien` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_lhv_khoa_bu` | BEFORE UPDATE | `lop_hoc_vien` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_hd_khoa_bi` | BEFORE INSERT | `hoa_don` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_hd_khoa_bu` | BEFORE UPDATE | `hoa_don` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_tt_thoi_hoc_bi` | BEFORE INSERT | `thanh_toan` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_tt_thoi_hoc_bu` | BEFORE UPDATE | `thanh_toan` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_dxn_quyen_bi` | BEFORE INSERT | `don_xin_nghi` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_dxn_quyen_bu` | BEFORE UPDATE | `don_xin_nghi` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_nghi_lop_bi` | BEFORE INSERT | `yeu_cau_nghi_lop` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_nghi_lop_bu` | BEFORE UPDATE | `yeu_cau_nghi_lop` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_nghi_lop_au` | AFTER UPDATE | `yeu_cau_nghi_lop` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_hoc_bu_bi` | BEFORE INSERT | `hoc_bu_hoc_vien` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_hoc_bu_bu` | BEFORE UPDATE | `hoc_bu_hoc_vien` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_quyen_luong_bi` | BEFORE INSERT | `role_group_function` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_quyen_luong_bu` | BEFORE UPDATE | `role_group_function` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_don_gia_bi` | BEFORE INSERT | `lich_su_don_gia_gio` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_don_gia_bu` | BEFORE UPDATE | `lich_su_don_gia_gio` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_don_gia_bd` | BEFORE DELETE | `lich_su_don_gia_gio` | [triggers/business_rules.sql](../database/triggers/business_rules.sql) |
| `trg_gd_bi` | BEFORE INSERT | `giao_dich_truc_tuyen` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_gd_bu` | BEFORE UPDATE | `giao_dich_truc_tuyen` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_gd_bd` | BEFORE DELETE | `giao_dich_truc_tuyen` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_sk_bu` | BEFORE UPDATE | `su_kien_thanh_toan` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_sk_bd` | BEFORE DELETE | `su_kien_thanh_toan` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_hd_thong_bao_ai` | AFTER INSERT | `hoa_don` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_hd_thong_bao_au` | AFTER UPDATE | `hoa_don` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_tt_thong_bao_ai` | AFTER INSERT | `thanh_toan` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_lhv_admin_bi` | BEFORE INSERT | `lop_hoc_vien` | [triggers/payments.sql](../database/triggers/payments.sql) |
| `trg_lhv_admin_bu` | BEFORE UPDATE | `lop_hoc_vien` | [triggers/payments.sql](../database/triggers/payments.sql) |

Dữ liệu demo local ngày 17/11/2026 dùng `database/seeders/demo-thu-cong.sql`. `XOA` dọn 31 bảng nghiệp vụ và giữ tài khoản/mật khẩu, quyền, danh mục chuẩn và định danh vai trò. `THEM` tái sử dụng tài khoản cùng hồ sơ vai trò đã giữ để tạo lại dữ liệu sáu vai trò. Script dùng charset/collation tường minh cho các mã so sánh, kiểm tra xung đột mã hồ sơ và chạy lặp ổn định. Bộ kiểm thử DB riêng kiểm tra số lượng, dữ liệu trùng, chu trình thêm/xóa/thêm và giữ nguyên thông tin đăng nhập.
