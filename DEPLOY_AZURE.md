# Hướng dẫn Triển khai `cellphones-crm-deploy` lên Azure VM (Từ con số 0)

Tài liệu này hướng dẫn từng bước triển khai WordPress + Cổng khách hàng + Custom App IMEI + Caddy HTTPS miễn phí lên máy ảo **Azure Virtual Machine** bằng gói **Azure for Students (\$100 credit)**.

---

## Phần 1: Cài đặt Cảnh báo Ngân sách (Budget Alert) trên Azure Portal
Làm bước này **trước khi tạo máy ảo** để kiểm soát \$100 credit sinh viên:
1. Đăng nhập [Azure Portal](https://portal.azure.com).
2. Ở ô tìm kiếm trên cùng, gõ **`Cost Management + Billing`** $\rightarrow$ chọn **Budgets** (ở menu bên trái) $\rightarrow$ bấm **+ Add**.
3. Đặt tên Budget (ví dụ: `crm-student-budget`), chọn **Reset period:** `Monthly`, **Amount:** `50` (USD).
4. Sang bước **Set alerts**, tạo 2 mức cảnh báo:
   * `40%` (\$20) $\rightarrow$ nhập email của bạn để nhận thông báo sớm.
   * `80%` (\$40) $\rightarrow$ nhập email của bạn.
5. Bấm **Create**.

---

## Phần 2: Tạo Azure VM (`Standard_B2ats_v2` – Ubuntu 24.04 LTS) & Mở Tường lửa
1. Ở ô tìm kiếm trên cùng Azure Portal, gõ **`Virtual machines`** $\rightarrow$ bấm **Create** $\rightarrow$ **Azure virtual machine**.
2. Ở tab **Basics**:
   * **Subscription:** `Azure for Students`
   * **Resource group:** Bấm *Create new*, đặt tên `rg-cellphones-crm` (dễ gom toàn bộ tài nguyên để xóa sạch sau khi nộp đồ án).
   * **Virtual machine name:** `vm-cellphones-crm`
   * **Region:** Chọn **`(Asia Pacific) East Asia`** *(nếu tài khoản được mở `Southeast Asia` thì cũng chọn được).*
   * **Image:** `Ubuntu Server 24.04 LTS - x64 Gen2`
   * **Size:** **`Standard_B2ats_v2`** (2 vCPU, 1 GiB RAM — khoảng \$0.0131/giờ ~ \$9.5/tháng; **bắt buộc tạo thêm 2GB Swap ở Phần 4.3** để chạy êm MariaDB + WordPress + Caddy). *(Nếu muốn dư dả RAM hơn về sau có thể nâng lên `Standard_B1ms` 2 GiB RAM hoặc `Standard_B2s` 4 GiB RAM).*
   * **Authentication type:** `SSH public key`
   * **Username:** `azureuser`
   * **SSH public key source:** `Generate new key pair` $\rightarrow$ đặt tên `vm-cellphones-crm_key`.
   * **Public inbound ports:** Chọn `Allow selected ports` $\rightarrow$ tích đủ 3 cổng: **`SSH (22)`**, **`HTTP (80)`**, **`HTTPS (443)`**.
3. Sang tab **Disks**: giữ mặc định (OS disk 30 GiB `Premium_LRS` hoặc đổi `Standard SSD` nếu muốn tiết kiệm thêm).
4. Bấm **Review + create** $\rightarrow$ bấm **Create** $\rightarrow$ khi hộp thoại hiện ra, bấm **Download private key and create resource** để tải tệp `vm-cellphones-crm_key.pem` về máy (mặc định lưu tại `C:\Users\<TenBan>\Downloads\vm-cellphones-crm_key.pem`).
5. Đợi ~1–2 phút đến khi hiện *Your deployment is complete* $\rightarrow$ bấm **Go to resource**.

---

## Phần 3: Gắn Tên miền Miễn phí của Azure (Để Caddy tự cấp SSL HTTPS)
1. Trong trang tổng quan VM `vm-cellphones-crm`, ở dòng **Public IP address**, bấm vào địa chỉ IP (hoặc vào mục **Networking** $\rightarrow$ bấm tên Public IP `vm-cellphones-crm-ip`).
2. Ở menu bên trái chọn **Settings $\rightarrow$ Configuration**.
3. Ở ô **DNS name label (optional)**, nhập tên duy nhất (chữ thường, số, gạch ngang), ví dụ: `cellphones-crm-huy`.
4. Bấm **Save** ở trên cùng. Tên miền miễn phí của bạn sẽ có dạng:
   * `cellphones-crm-huy.eastasia.cloudapp.azure.com`
   * *(Nếu bạn tạo VM ở region khác như `southeastasia` hoặc `japaneast`, copy nguyên chuỗi hiển thị ở Azure Portal).*
5. Kiểm tra lại mục **Networking $\rightarrow$ Network settings** của VM: chắc chắn chỉ mở Inbound ports **`22`**, **`80`**, **`443`** (tuyệt đối không mở `8081` hay `3306` ra ngoài).

---

## Phần 4: SSH vào VM từ Windows PowerShell, Tạo 2GB Swap & Cài Docker
Mở **PowerShell** trên Windows của bạn:

1. **Khóa quyền tệp `.pem`** (Windows OpenSSH sẽ từ chối kết nối nếu `.pem` chưa thu quyền người khác):
   ```powershell
   $key = "$HOME\Downloads\vm-cellphones-crm_key.pem"
   icacls $key /inheritance:r
   icacls $key /grant:r "${env:USERNAME}:(R)"
   ```
2. **Kết nối SSH vào máy ảo Ubuntu** *(thay `<ten-mien>` bằng chuỗi DNS ở Phần 3, VD: `cellphones-crm-huy.eastasia.cloudapp.azure.com`)*:
   ```powershell
   ssh -i $key azureuser@<ten-mien>.eastasia.cloudapp.azure.com
   ```
   *(Gõ `yes` khi được hỏi xác nhận fingerprint lần đầu).*

3. **Tạo 2GB Swap & chỉnh `vm.swappiness=20`** (**bắt buộc** trên VM 1 GiB RAM `Standard_B2ats_v2` để MariaDB + WordPress + Caddy không bị OOM crash và tận dụng tối đa RAM thật):
   ```bash
   sudo fallocate -l 2G /swapfile
   sudo chmod 600 /swapfile
   sudo mkswap /swapfile
   sudo swapon /swapfile
   echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
   echo 'vm.swappiness=20' | sudo tee -a /etc/sysctl.conf
   sudo sysctl -p
   free -h
   ```

4. **Cài đặt Docker Engine & Docker Compose v2:**
   ```bash
   sudo apt-get update
   sudo apt-get install -y ca-certificates curl git openssl
   curl -fsSL https://get.docker.com | sudo sh
   sudo usermod -aG docker $USER
   newgrp docker
   docker compose version
   ```

---

## Phần 5: Kéo Code, Cấu hình `.env`, Phân quyền UID `33` & Khởi chạy HTTPS
Thực hiện ngay trong phiên SSH trên Ubuntu VM:

1. **Clone repository:**
   ```bash
   git clone https://github.com/Qhuy108/cellphones-crm-deploy.git
   cd cellphones-crm-deploy
   ```

2. **Sinh chuỗi mật khẩu & bí mật sạch (chỉ chữ-số hex, không chứa `/`, `+`, `?`, `#`):**
   ```bash
   openssl rand -hex 16   # Dùng làm WP_DB_PASSWORD
   openssl rand -hex 16   # Dùng làm WP_DB_ROOT_PASSWORD
   openssl rand -hex 24   # Dùng làm CELLPHONES_WEBHOOK_SECRET (48 ký tự hex)
   ```

3. **Tạo và điền tệp `.env` từ `.env.example`:**
   ```bash
   cp .env.example .env
   nano .env
   ```
   Điền chính xác các trường sau:
   * `SITE_DOMAIN`: tên miền Azure ở Phần 3 (VD: `cellphones-crm-huy.eastasia.cloudapp.azure.com`).
   * `WP_DB_PASSWORD`, `WP_DB_ROOT_PASSWORD`: 2 chuỗi ngẫu nhiên vừa sinh.
   * `MOCK_MODE=false`
   * `ODOO_BASE_URL=https://uit-crm-cellphones.odoo.com`
   * `ODOO_DB=uit-crm-cellphones`
   * `ODOO_USER_API_KEY`: User API Key tạo trong *Odoo $\rightarrow$ Preferences $\rightarrow$ Account Security $\rightarrow$ API Keys* (KHÔNG dùng MCP Key).
   * `AI_BASE_URL=https://api.deploy.com/api/v1` và `AI_MODEL=deepseek-ai/deepseek-v4.1-flash-1017`
   * `AI_API_KEY`: API Key trên nền tảng Deploy (chuẩn OpenAI-compatible; có thể để trống nếu muốn chạy Fallback).
   * `CELLPHONES_WEBHOOK_SECRET`: chuỗi 48 ký tự hex vừa sinh.
   *(Lưu trong `nano`: bấm `Ctrl + O` $\rightarrow$ `Enter` $\rightarrow$ `Ctrl + X`).*

   *(Khuyến nghị)* Kiểm tra nhanh kết nối Odoo và Deploy AI từ VM trước khi bật stack:
   ```bash
   sed -i 's/\r$//' .env
   set -a; source .env; set +a
   curl -s -o /dev/null -w "Odoo HTTP:%{http_code}\n" "$ODOO_BASE_URL/json/2/product.product/search_read" \
     -H "Authorization: Bearer $ODOO_USER_API_KEY" -H "X-Odoo-Database: $ODOO_DB" \
     -H "Content-Type: application/json" -d '{"domain":[["default_code","ilike","SP-"]],"fields":["id"],"limit":1}'
   curl -s -o /dev/null -w "AI HTTP:%{http_code}\n" "$AI_BASE_URL/chat/completions" \
     -H "Authorization: Bearer $AI_API_KEY" -H "Content-Type: application/json" \
     -d "{\"model\":\"$AI_MODEL\",\"max_tokens\":20,\"messages\":[{\"role\":\"user\",\"content\":\"ping\"}]}"
   ```

4. **Phân quyền Linux bắt buộc cho container WordPress (`UID 33 = www-data`):**
   > **Cảnh báo:** Nếu bỏ qua bước này trên Ubuntu, container Apache/PHP không đọc được `/run/secrets/cellphones.env` và không ghi được cache `products.json` / rate-limit.
   ```bash
   sudo chown -R 33:33 cellphones-web/cache
   sudo chown "$USER:33" .env
   chmod 640 .env
   ```

5. **Khởi chạy toàn bộ hệ thống với Caddy HTTPS & kiểm tra RAM:**
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
   docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
   docker stats --no-stream && free -h
   ```
   Đợi ~15–20 giây để Caddy tự xin chứng chỉ SSL Let's Encrypt, kiểm tra log Caddy thấy `certificate obtained successfully`:
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml logs caddy --tail=50
   ```
   > **Tối ưu RAM cho VM `Standard_B2ats_v2` (1 GiB RAM):** `docker-compose.prod.yml` đã cấu hình sẵn `--innodb-buffer-pool-size=128M --performance-schema=OFF` cho `database` (MariaDB) để tránh tràn RAM khi chạy kèm WordPress + Caddy.

---

## Phần 6: Thiết lập WordPress & Nạp Dữ liệu IMEI Ban đầu
1. Mở trình duyệt truy cập **`https://<SITE_DOMAIN>`** (xác nhận có khóa xanh HTTPS, không bị cảnh báo chứng chỉ).
2. Hoàn tất màn hình cài đặt WordPress (chọn ngôn ngữ Tiếng Việt, đặt tên site & tài khoản Admin WordPress mạnh).
3. Vào **WP-Admin $\rightarrow$ Plugins $\rightarrow$ Installed Plugins** $\rightarrow$ bấm **Activate** plugin **`CellphoneS CRM Portal`**.
4. Mở lại `https://<SITE_DOMAIN>` kiểm tra dòng trạng thái nguồn sản phẩm hiển thị **`Đồng bộ trực tiếp từ Odoo`** (hoặc `Dữ liệu cache Odoo`) và thử đủ 4 tab (`Sản phẩm`, `Tư vấn`, `Giỏ hàng COD`, `Bảo hành & Tra cứu`).
5. **Chạy lệnh backfill nạp các phiếu giao hàng đã hoàn tất từ Odoo vào MariaDB:**
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml exec wordpress php /var/www/html/wp-content/plugins/cellphones-portal/custom-app/import-deliveries.php
   ```
6. **Kiểm tra Cổng Nhân viên & Nút Đồng bộ 1-Click:**
   * Truy cập `https://<SITE_DOMAIN>/?cellphones_staff=1` để kiểm tra bảng IMEI và **AI Copilot**.
   * Vào **WP-Admin $\rightarrow$ Tools $\rightarrow$ Bảo hành IMEI**, thử nhập ID một phiếu giao hàng (`stock.picking`) hoặc Ticket (`helpdesk.ticket`) vào khung **Đồng bộ thủ công từ Odoo (`/admin/sync`)** và bấm **Đồng bộ ngay**.

---

## Phần 7: Gắn Webhook Trên Odoo Automation
Vì Caddy đã làm sẵn cầu nối gắn header `X-Cellphones-Webhook`, trên Odoo SaaS (`https://uit-crm-cellphones.odoo.com`) bạn chỉ cần dán thẳng URL chứa bí mật vào Automation Webhook (không cần cấu hình custom header ở Odoo):

1. **Automation 1 – Đồng bộ IMEI khi xuất kho giao khách (`stock.picking`):**
   * **Model:** `Transfer (stock.picking)`
   * **Trigger:** Khi trạng thái `state` chuyển thành `done` (và là phiếu xuất giao khách hàng).
   * **Action:** `Send Webhook Notification`
   * **URL:** `https://<SITE_DOMAIN>/odoo-hook/<CELLPHONES_WEBHOOK_SECRET>/delivery`
   * **Fields gửi:** `id` (hoặc `picking_id`).
   > **Lưu ý bình thường:** Nếu đơn hàng chỉ có phụ kiện không bật `tracking = serial` (ví dụ củ sạc GaN 65W), endpoint trả HTTP `400` với thông báo *"Chưa có máy quản lý theo serial thực giao"*. Đây là cơ chế lọc đúng của `devices.php` (chỉ lưu máy có IMEI/Serial), không phải lỗi cấu hình.

2. **Automation 2 – Tự động xác minh Ticket bảo hành (`helpdesk.ticket`):**
   * **Model:** `Helpdesk Ticket (helpdesk.ticket)`
   * **Trigger:** On Create / On Update các trường `sale_order_id`, `x_studio_so_imei_serial`, `x_studio_san_pham_danh_muc`, `x_studio_cua_hang_tiep_nhan`.
   * **Action:** `Send Webhook Notification`
   * **URL:** `https://<SITE_DOMAIN>/odoo-hook/<CELLPHONES_WEBHOOK_SECRET>/ticket`
   * **Fields gửi:** `id` (hoặc `ticket_id`).

3. **Test Webhook nhanh từ máy tính hoặc VM:**
   ```bash
   curl -i -X POST "https://<SITE_DOMAIN>/odoo-hook/<CELLPHONES_WEBHOOK_SECRET>/delivery" \
     -H "Content-Type: application/json" \
     -d '{"id": 12}'
   ```

---

## Phần 8: Vận hành, Cập nhật Code & Dọn dẹp Credit Sau Đồ án

| Tác vụ | Lệnh chạy trong thư mục `cellphones-crm-deploy` trên VM |
| :--- | :--- |
| Xem log tất cả container | `docker compose -f docker-compose.yml -f docker-compose.prod.yml logs --tail=100` |
| Cập nhật code mới từ GitHub | `git pull && docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --force-recreate` |
| Khởi động lại WordPress sau khi sửa `.env` | `docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --force-recreate wordpress caddy` |
| Kiểm tra dung lượng RAM, Swap & Container | `docker stats --no-stream && free -h && df -h` |

### Dọn dẹp Azure sau khi bảo vệ đồ án xong (Tránh trừ tiếp credit)
1. Vào [Azure Portal](https://portal.azure.com) $\rightarrow$ **Resource groups** $\rightarrow$ chọn **`rg-cellphones-crm`**.
2. Bấm **Delete resource group**, gõ lại tên `rg-cellphones-crm` để xác nhận xóa toàn bộ VM, ổ đĩa và Public IP trong 1 lần bấm. *(Nếu chỉ muốn tạm dừng mà giữ nguyên ổ đĩa/IP để hôm sau bật lại thì dùng **Stop** VM, nhưng lưu ý Azure vẫn tính phí nhẹ cho ổ đĩa SSD & Static IP).*
