<?php
defined('ABSPATH') || exit;

function cps_imei_app_url(): string
{
    return add_query_arg('cellphones_staff', '1', home_url('/'));
}

function cps_imei_staff_page(): string
{
    if (!is_user_logged_in()) {
        return '<a href="' . esc_url(wp_login_url(cps_imei_app_url())) . '">Đăng nhập cổng nhân viên</a>';
    }
    if (!cps_imei_staff_allowed()) {
        return '<p>Tài khoản chưa được cấp quyền tra cứu IMEI.</p>';
    }
    wp_enqueue_style('cps-imei', plugins_url('staff.css', __FILE__), [], '2.0');
    wp_enqueue_script('cps-imei', plugins_url('staff.js', __FILE__), [], '2.0', true);
    ob_start();
    ?>
    <main class="cps-imei" data-rest="<?= esc_url(rest_url('cellphones/v1/')) ?>" data-nonce="<?= esc_attr(wp_create_nonce('wp_rest')) ?>">
        <header class="imei-bar"><strong>CellphoneS <span>/ Cổng nhân viên</span></strong>
            <a href="<?= esc_url(home_url('/')) ?>">Về website</a></header>
        <div class="imei-workspace">
            <section>
                <h1>Hồ sơ bảo hành</h1>
                <label class="imei-search">Lọc theo IMEI / serial
                    <input type="search" maxlength="64" autocomplete="off" placeholder="Nhập mã máy" data-filter>
                </label>
                <div class="imei-scroll"><table>
                    <thead><tr><th>IMEI / serial</th><th>Nơi giao</th><th>Ngày mua</th><th>Hết hạn</th></tr></thead>
                    <tbody></tbody>
                </table></div>
                <p data-list-status role="status"></p>
                <nav aria-label="Phân trang hồ sơ"><button data-prev disabled>Trang trước</button>
                    <span data-page></span><button data-next disabled>Trang sau</button></nav>
                <section data-detail aria-live="polite"></section>
            </section>
            <aside><h2>Gemini Copilot</h2>
                <div class="imei-thread" role="log" aria-label="Cuộc trò chuyện"></div>
                <form data-chat><label for="imei-message">Tin nhắn</label>
                    <div><input id="imei-message" name="message" placeholder="Nhắn Gemini…" maxlength="1500" required autocomplete="off">
                    <button>Gửi</button></div>
                </form>
            </aside>
        </div>
    </main>
    <?php
    return ob_get_clean();
}
add_shortcode('cellphones_staff_portal', 'cps_imei_staff_page');

add_action('template_redirect', static function () {
    if (($_GET['cellphones_staff'] ?? '') !== '1') {
        return;
    }
    nocache_headers();
    if (!is_user_logged_in()) {
        auth_redirect();
        exit;
    }
    if (!cps_imei_staff_allowed()) {
        wp_die('Tài khoản chưa được cấp quyền tra cứu IMEI.', '', ['response' => 403]);
    }
    $page = cps_imei_staff_page();
    ?><!doctype html>
    <html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Cổng nhân viên | CellphoneS</title><?php wp_print_styles(['cps-imei']); ?></head>
    <body class="imei-app"><?= $page ?><?php wp_scripts()->do_items(['cps-imei'], 1); ?></body></html><?php
    exit;
}, 0);

add_action('admin_menu', static function () {
    add_management_page('Bảo hành IMEI', 'Bảo hành IMEI', 'manage_options', 'cellphones-imei', static function () {
        $syncUrl = esc_url(rest_url('cellphones/v1/admin/sync'));
        $nonce = esc_attr(wp_create_nonce('wp_rest'));
        ?>
        <div class="wrap">
            <h1>Bảo hành IMEI</h1>
            <p><a class="button button-primary" href="<?= esc_url(cps_imei_app_url()) ?>">Mở cổng nhân viên</a></p>

            <div class="card" style="max-width:560px;margin-top:16px;padding:16px 20px;">
                <h2 style="margin-top:0;">Đồng bộ thủ công từ Odoo (<code>/admin/sync</code>)</h2>
                <p>Dùng để kích hoạt đồng bộ phiếu giao hàng hoặc xác minh Ticket bảo hành theo ID Odoo (chỉ hoạt động khi <code>MOCK_MODE=false</code>).</p>
                <form id="cps-admin-sync" data-url="<?= $syncUrl ?>" data-nonce="<?= $nonce ?>">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="cps-sync-type">Loại chứng từ</label></th>
                            <td>
                                <select id="cps-sync-type" name="type">
                                    <option value="delivery">Phiếu giao hàng (stock.picking)</option>
                                    <option value="ticket">Phiếu hỗ trợ (helpdesk.ticket)</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="cps-sync-id">ID bản ghi Odoo</label></th>
                            <td><input id="cps-sync-id" name="record_id" type="number" min="1" step="1" required placeholder="VD: 12 hoặc 42" class="regular-text"></td>
                        </tr>
                    </table>
                    <p class="submit"><button type="submit" class="button button-secondary" id="cps-sync-btn">Đồng bộ ngay</button></p>
                </form>
                <pre id="cps-sync-result" style="display:none;background:#f6f7f7;border:1px solid #dcdcde;padding:10px;overflow:auto;max-height:260px;"></pre>
            </div>
        </div>
        <script>
        (() => {
            const form = document.getElementById('cps-admin-sync');
            const btn = document.getElementById('cps-sync-btn');
            const out = document.getElementById('cps-sync-result');
            if (!form) return;
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                if (btn.disabled) return;
                btn.disabled = true;
                btn.textContent = 'Đang đồng bộ...';
                out.style.display = 'block';
                out.textContent = 'Đang gửi yêu cầu tới Odoo...';
                try {
                    const res = await fetch(form.dataset.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': form.dataset.nonce
                        },
                        body: JSON.stringify({
                            type: form.elements.type.value,
                            record_id: Number(form.elements.record_id.value)
                        })
                    });
                    const body = await res.json();
                    out.textContent = JSON.stringify(body, null, 2);
                } catch (err) {
                    out.textContent = 'Lỗi kết nối: ' + (err && err.message ? err.message : String(err));
                } finally {
                    btn.disabled = false;
                    btn.textContent = 'Đồng bộ ngay';
                }
            });
        })();
        </script>
        <?php
    });
});
