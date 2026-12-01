<?php
declare(strict_types=1);

function cps_imei_ai_chat(array $payload): array {
    $url = rtrim(AI_BASE_URL, '/') . '/chat/completions';
    $response = wp_remote_post($url, [
        'timeout' => 25,
        'redirection' => 0,
        'headers' => [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer ' . AI_API_KEY,
        ],
        'body' => wp_json_encode($payload),
    ]);
    $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    if (is_wp_error($response) || $code < 200 || $code >= 300) {
        throw new RuntimeException('AI Copilot chưa phản hồi.');
    }
    $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
    return is_array($decoded) ? ($decoded['choices'][0]['message'] ?? []) : [];
}

// Thay mã máy bằng bí danh trước khi gửi nội dung hội thoại cho AI.
function cps_imei_chat_text(string $text, array &$serials): string
{
    $text = preg_replace('/[\w.+-]+@[\w.-]+\.[a-z]{2,}/iu', '[email]', $text);
    $text = preg_replace_callback('/\b(?:IMEI-[\w-]+|\d{15}|(?:serial|imei)\s*[:#]?\s+[A-Z0-9][A-Z0-9_-]*\d[A-Z0-9_-]*)\b/iu', static function ($match) use (&$serials) {
        $serial = preg_replace('/^(?:serial|imei)\s*[:#]?\s+/iu', '', $match[0]);
        $alias = array_search($serial, $serials, true);
        if ($alias === false) {
            $alias = 'MAY_' . (count($serials) + 1);
            $serials[$alias] = $serial;
        }
        return $alias;
    }, $text);
    return preg_replace('/(?<!\d)(?:\+84|0084|0)(?:[ .-]?\d){9,10}(?!\d)/', '[điện thoại]', $text);
}

function cps_imei_chat_facts(string $name, array $args, array $serials): array
{
    switch ($name) {
        case 'lookup_imei':
        case 'get_repair_history':
            $alias = $args['device'] ?? '';
            if (!is_string($alias) || !isset($serials[$alias])) {
                return ['clarify' => 'Hỏi người dùng mã IMEI hoặc serial cụ thể.'];
            }
            $lookup = cps_imei_lookup($serials[$alias]);
            $facts = ['máy' => $alias, 'ngày đối chiếu' => $lookup['Ngày đối chiếu'], 'thời hạn' => $lookup['Thời hạn']];
            foreach ($lookup['Hồ sơ'] as $row) {
                $facts['hồ sơ'][] = ['ngày mua' => $row['purchase_date'], 'hết hạn' => $row['warranty_end'], 'nơi giao' => $row['branch_code']];
            }
            if (isset($lookup['Sửa chữa'])) {
                $facts['sửa chữa'] = [];
                foreach ($lookup['Sửa chữa'] as $repair) {
                    $facts['sửa chữa'][] = ['ngày' => $repair['create_date'], 'trạng thái' => $repair['state']];
                }
            }
            if (isset($lookup['Cảnh báo'])) {
                $facts['cảnh báo'] = $lookup['Cảnh báo'];
            }
            return $facts;
        case 'get_ticket_status':
            $id = cps_imei_id($args['id'] ?? null);
            $ticket = cps_imei_ticket($id);
            return ['ticket' => $id, 'trạng thái' => $ticket['stage_id'][1] ?? 'Chưa xác định'];
        case 'get_branch_inventory':
            $id = cps_imei_id($args['id'] ?? null);
            $branch = $args['branch'] ?? '';
            if (!is_string($branch) || !isset(CPS_IMEI_LOCATIONS[$branch])) {
                return ['clarify' => 'Hỏi chi nhánh cần tra cứu.'];
            }
            $stock = cps_imei_read('stock.quant', [['product_id', '=', $id], ['location_id', 'child_of', CPS_IMEI_LOCATIONS[$branch]]], ['quantity', 'reserved_quantity']);
            $quantity = array_sum(array_column($stock, 'quantity'));
            return ['biến thể' => $id, 'chi nhánh' => $branch, 'tồn thực tế' => $quantity,
                'chưa giữ chỗ' => $quantity - array_sum(array_column($stock, 'reserved_quantity'))];
        default:
            throw new DomainException('Chức năng tra cứu không hợp lệ.');
    }
}

function cps_imei_copilot(array $input): array
{
    cps_imei_config();
    $message = $input['message'] ?? '';
    if (!is_string($message) || trim($message) === '' || mb_strlen($message) > 1500) {
        throw new InvalidArgumentException('Nhập tin nhắn tối đa 1500 ký tự.');
    }
    if (!AI_API_KEY) {
        throw new DomainException('Quản trị viên cần đặt AI_API_KEY trong .env để dùng AI Copilot.');
    }
    $key = 'cps_chat_' . get_current_user_id();
    $calls = (int) get_transient($key);
    if ($calls >= 8) {
        throw new DomainException('Hãy gửi lại sau một phút.');
    }
    set_transient($key, $calls + 1, 60);

    $serials = [];
    $messages = [[
        'role' => 'system',
        'content' => 'Trò chuyện bằng tiếng Việt. Trả lời câu hỏi chung trực tiếp. Với dữ liệu nghiệp vụ cụ thể, dùng hàm đọc và nêu căn cứ. Nếu thiếu mã, hỏi lại trong chat. Không bịa ID, không thay đổi dữ liệu hay quyết định sửa miễn phí.',
    ]];
    $history = $input['history'] ?? [];
    if (!is_array($history)) {
        throw new InvalidArgumentException('Lịch sử hội thoại không hợp lệ.');
    }
    foreach (array_slice($history, -8) as $turn) {
        if (!in_array($turn['role'] ?? '', ['user', 'model', 'assistant'], true) || !is_string($turn['text'] ?? null)) {
            throw new InvalidArgumentException('Tin nhắn trong hội thoại không hợp lệ.');
        }
        $role = $turn['role'] === 'model' ? 'assistant' : $turn['role'];
        $text = cps_imei_chat_text(mb_substr($turn['text'], 0, 3000), $serials);
        $messages[] = ['role' => $role, 'content' => $text];
    }
    $messages[] = ['role' => 'user', 'content' => cps_imei_chat_text($message, $serials)];

    $device = ['device' => ['type' => 'string', 'description' => 'Bí danh MAY_n trong hội thoại']];
    $id = ['id' => ['type' => 'integer', 'description' => 'ID Odoo do người dùng cung cấp']];
    $methods = [
        'lookup_imei' => ['Tra hồ sơ và thời hạn bảo hành', $device],
        'get_repair_history' => ['Tra lịch sử sửa chữa của máy', $device],
        'get_ticket_status' => ['Tra tiến độ Ticket', $id],
        'get_branch_inventory' => ['Tra tồn kho biến thể', $id + ['branch' => ['type' => 'string', 'enum' => array_keys(CPS_IMEI_LOCATIONS)]]],
    ];
    $tools = [];
    foreach ($methods as $name => [$description, $fields]) {
        $tools[] = [
            'type' => 'function',
            'function' => [
                'name' => $name,
                'description' => $description,
                'parameters' => [
                    'type' => 'object',
                    'properties' => $fields,
                    'required' => array_keys($fields),
                ],
            ],
        ];
    }

    $assistant = cps_imei_ai_chat([
        'model' => AI_MODEL,
        'max_tokens' => 800,
        'messages' => $messages,
        'tools' => $tools,
        'tool_choice' => 'auto',
    ]);

    $toolCalls = $assistant['tool_calls'] ?? [];
    if (is_array($toolCalls) && $toolCalls) {
        $assistantMsg = [
            'role' => 'assistant',
            'content' => (string) ($assistant['content'] ?? ''),
            'tool_calls' => $toolCalls,
        ];
        if (array_key_exists('reasoning_content', $assistant) && $assistant['reasoning_content'] !== null) {
            $assistantMsg['reasoning_content'] = $assistant['reasoning_content'];
        }
        $messages[] = $assistantMsg;
        foreach ($toolCalls as $call) {
            $fnName = (string) ($call['function']['name'] ?? '');
            $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
            $facts = cps_imei_chat_facts($fnName, is_array($args) ? $args : [], $serials);
            $messages[] = [
                'role' => 'tool',
                'tool_call_id' => (string) ($call['id'] ?? ''),
                'content' => wp_json_encode($facts),
            ];
        }
        $assistant = cps_imei_ai_chat([
            'model' => AI_MODEL,
            'max_tokens' => 800,
            'messages' => $messages,
            'tools' => $tools,
            'tool_choice' => 'none',
        ]);
    }

    $answer = trim((string) ($assistant['content'] ?? ''));
    if ($answer === '') {
        throw new DomainException('AI Copilot chưa trả lời được. Hãy gửi lại tin nhắn.');
    }
    return ['Trả lời' => strtr($answer, $serials)];
}
