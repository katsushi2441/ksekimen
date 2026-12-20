<?php
/**
 * Kurage 石綿事前調査台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた ksekimen.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI は読むだけ：工事の一覧と1件の中身（報告・建設リサイクル法の届出が要るかの目安、点検）、部位・建材の記録、期限、報告システムに入れる値。
 * 登録・変更はできない。石綿の有無を決めるのは調査者、報告・届出の要否の最終判断は調査者と元請。報告システムへ送ることもしない（送信の API は無い）。
 *
 * サーバー側の準備: ksekimen_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KS_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add ksekimen \
 *     -e KSEKIMEN_URL=https://example.co.jp/sekimen/ksekimen.php \
 *     -e KSEKIMEN_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/ksekimen_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KSEKIMEN_URL') ?: '';
$TOKEN = getenv('KSEKIMEN_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KSEKIMEN_URL と KSEKIMEN_TOKEN を環境変数で渡してください。\n例: claude mcp add ksekimen -e KSEKIMEN_URL=https://example.co.jp/sekimen/ksekimen.php -e KSEKIMEN_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KSEKIMEN_URL は https:// で指定してください（合言葉が平文で流れるため）。\n");
    exit(1);
}

function ks_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KSEKIMEN-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KSEKIMEN_URL が ksekimen.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$TOOLS = [
    ['name' => 'ks_projects', 'description' => '工事の一覧。工事名・建築物か工作物か・解体か改修か・状態・場所・工期・事前調査結果の報告が要るかの目安と報告日・建設リサイクル法の届出の目安・材料の有／みなし／無／未定の数・点検の数。', 'inputSchema' => $S([])],
    ['name' => 'ks_project', 'description' => '工事1件：概要・床面積・請負代金・着工日・報告と建設リサイクル法の目安と根拠の条文・届出対象の材料・事前調査（方法・調査終了日・調査者と区分・分析）・点検・期限。', 'inputSchema' => $S(['id' => $int('工事の ID（ks_projects で調べる）')], ['id'])],
    ['name' => 'ks_materials', 'description' => '工事の部位・建材の記録：部位・材料の種類・レベル（通称）・有／みなし／無・判断の根拠・分析の有無と機関・届出対象か・写真の有無。', 'inputSchema' => $S(['project_id' => $int('工事の ID')], ['project_id'])],
    ['name' => 'ks_due', 'description' => '期限の一覧：事前調査結果の報告・発注者への説明・届出対象特定工事の届出・労基署への計画の届出・建設リサイクル法の届出・記録の保存期限（残り日数つき）。', 'inputSchema' => $S([])],
    ['name' => 'ks_report_values', 'description' => '石綿事前調査結果報告システムに入れる値（一括申請用 CSV の項目の並び）と、入れるべきなのに空の項目。', 'inputSchema' => $S(['project_id' => $int('工事の ID')], ['project_id'])],
];
$MAP = ['ks_projects' => 'projects', 'ks_project' => 'project', 'ks_materials' => 'materials', 'ks_due' => 'due', 'ks_report_values' => 'report_values'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'ksekimen', 'version' => '0.1.0'],
                'instructions' => 'Kurage 石綿事前調査台帳（解体・改修工事の元請が、石綿（アスベスト）の事前調査の記録・掲示・事前調査結果の報告に入れる値・建設リサイクル法の届出を管理する台帳）を読むだけの窓口です。報告がまだの工事を探す、期限が近いものを並べる、報告システムに入れる値と空欄を確かめる、といった使い方をします。報告・届出の要否と期限は入れた値から出した目安なので断定せず、最終判断は調査者と元請だと伝えてください。石綿の有無はシステムの判定ではなく調査者の記録です。報告システムへの送信はしていません。登録・変更はできません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = ks_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
