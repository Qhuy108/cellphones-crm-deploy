# CellphoneS CRM Customer Portal

Cổng khách hàng phục vụ đồ án CRM, chạy trên WordPress và MariaDB bằng Docker Compose. Chế độ mô phỏng dùng dữ liệu mẫu để trình diễn. Có thể kết nối Odoo để sử dụng dữ liệu nghiệp vụ.

## 1. Clone repository

Cài Git và Docker có Compose v2 trở lên. Trên Windows hoặc macOS, mở Docker Desktop và chờ Docker Engine khởi động.

```sh
git clone https://github.com/Qhuy108/cellphones-crm-deploy.git
cd cellphones-crm-deploy
docker compose version
```

Nếu GitHub yêu cầu xác thực, dùng tài khoản đã được cấp quyền truy cập repository.

## 2. Tạo cấu hình

Sao chép file mẫu `.env.example` thành `.env` cùng thư mục với `docker-compose.yml` và thay các mật khẩu mẫu bằng giá trị ngẫu nhiên riêng trước khi khởi động:

```sh
cp .env.example .env
```

Giữ `.env` ngoài Git. File `cellphones-web/config.php` có sẵn trong repository và đọc cấu hình từ `.env` được mount ở chế độ chỉ đọc trong container.

## 3. Khởi động và thiết lập WordPress

Chạy từ thư mục gốc repository.

```sh
docker compose config --quiet
docker compose up -d
docker compose ps
```

1. Mở [WordPress trên cổng 8081](http://127.0.0.1:8081/) và hoàn tất cài đặt. Tạo tài khoản quản trị WordPress trong màn hình thiết lập.
2. Đăng nhập quản trị, vào **Plugins → Installed Plugins** và kích hoạt **CellphoneS CRM Portal**. Lần kích hoạt đầu tiên sẽ tạo và đặt trang cổng khách hàng làm trang chủ.
3. Mở lại trang chủ để kiểm tra danh mục mẫu. Đăng nhập bằng tài khoản quản trị hoặc tài khoản có vai trò **Nhân viên IMEI** để mở [cổng nhân viên](http://127.0.0.1:8081/?cellphones_staff=1).

Docker chỉ lắng nghe trên `127.0.0.1:8081`. Nếu cổng bị chiếm, đổi cổng phía máy chủ trong `docker-compose.yml`, ví dụ `127.0.0.1:8082:80`, rồi chạy lại `docker compose up -d` và mở địa chỉ tương ứng.

## 4. Kết nối Odoo nếu cần

1. Trong `.env`, điền `ODOO_BASE_URL` bằng URL HTTPS của Odoo, `ODOO_DB` bằng tên cơ sở dữ liệu và `ODOO_USER_API_KEY` bằng khóa API JSON-2 của tài khoản có quyền phù hợp. Đặt `MOCK_MODE=false`. Điền `AI_BASE_URL`, `AI_MODEL`, `AI_API_KEY` nếu muốn bật AI phân loại & Copilot.
2. Áp dụng cấu hình bằng `docker compose up -d --force-recreate wordpress`.
3. Mở trang chủ và kiểm tra nhãn nguồn dữ liệu. `Dữ liệu Odoo` cho biết danh mục được lấy từ Odoo. `Dữ liệu cache Odoo` cho biết danh mục đang được đọc từ bộ nhớ đệm. Nguồn dự phòng cho biết danh mục đang dùng dữ liệu mẫu.

Chế độ kết nối Odoo có thể tạo hồ sơ CRM, đơn bán hàng và phiếu bảo hành. Chỉ gửi biểu mẫu thử bằng dữ liệu được phép dùng trong môi trường của nhóm.

### Triển khai HTTPS lên Azure VM và đồng bộ IMEI

> **Hướng dẫn chi tiết từng bước từ con số 0 cho Azure for Students:** Xem tệp [DEPLOY_AZURE.md](./DEPLOY_AZURE.md) (gồm `docker-compose.prod.yml` + `Caddyfile` tự động cấp SSL HTTPS qua `*.cloudapp.azure.com`).

1. Khi chạy production sau Caddy (`docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d`), `docker-compose.yml` đã cấu hình sẵn `WORDPRESS_CONFIG_EXTRA` nhận diện `HTTP_X_FORWARDED_PROTO=https`.
2. Để bật webhook, đặt `CELLPHONES_WEBHOOK_SECRET` là chuỗi hex tối thiểu 32 ký tự trong `.env` (sinh bằng `openssl rand -hex 24`). Trên Odoo Automation, gọi qua cầu nối Caddy `/odoo-hook/<SECRET>/delivery` và `/odoo-hook/<SECRET>/ticket` (Caddy sẽ tự chèn header `X-Cellphones-Webhook`), hoặc vào **WP-Admin → Tools → Bảo hành IMEI** dùng nút đồng bộ thủ công 1-click (`/admin/sync`).
3. Các đường dẫn nội bộ tương ứng trên WordPress:

| Sự kiện | Đường dẫn qua Caddy Webhook Bridge | Đường dẫn WordPress gốc |
| --- | --- | --- |
| Phiếu giao | `/odoo-hook/<SECRET>/delivery` | `/?rest_route=/cellphones/v1/webhooks/odoo/delivery` |
| Phiếu hỗ trợ | `/odoo-hook/<SECRET>/ticket` | `/?rest_route=/cellphones/v1/webhooks/odoo/ticket` |

Để nhập hồ sơ IMEI từ các phiếu giao đã hoàn tất trước khi bật Automation, chạy lệnh sau sau khi WordPress và plugin đã được thiết lập.

```sh
docker compose exec wordpress php /var/www/html/wp-content/plugins/cellphones-portal/custom-app/import-deliveries.php
```

## Vận hành

| Việc cần làm | Lệnh |
| --- | --- |
| Xem trạng thái | `docker compose ps` |
| Xem log | `docker compose logs --tail=100 wordpress database` |
| Dừng dịch vụ | `docker compose stop` |
| Chạy lại dịch vụ | `docker compose up -d` |
| Gỡ container và mạng Compose, giữ dữ liệu | `docker compose down` |

Khi dùng lại volume MariaDB, giữ thông tin kết nối trong `.env` khớp với cơ sở dữ liệu đã khởi tạo. Đổi giá trị mật khẩu trong file không tự đổi mật khẩu đã lưu trong MariaDB. Lệnh `docker compose down -v` xóa các volume WordPress và MariaDB của dự án.

Xem thêm [hướng dẫn triển khai Azure VM](./DEPLOY_AZURE.md), [tài liệu Custom App IMEI](./docs/custom-app/ARCHITECTURE_Student_MVP_v2.0.md) và [đặc tả nghiệp vụ và API](./DAC_TA_WEB_PHP_ODOO_CRM.md).
