<?php
/**
 * Kurage 屋根外壁点検台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kyane.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・建物・面と点検・傷みの場所・期限・直しと確かめ・飛行の記録・報告書の材料・決まり）と、点検の記録と報告書のまとめの下書きを作ることだけ。
 * 下書きは人が台帳の画面で確かめるまで、記録・期限・報告・直しの一覧に入らない。登録・変更・削除はできない。
 * 依頼主の連絡先と住所・操縦者の名前と番号・社内のメモ・現場への連絡・写真・使う人の一覧は、サーバーの側で出さない。
 *
 * サーバー側の準備: kyane_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KY_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kyane \
 *     -e KYANE_URL=https://example.co.jp/yane/kyane.php \
 *     -e KYANE_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kyane_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KYANE_URL') ?: '';
$TOKEN = getenv('KYANE_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KYANE_URL と KYANE_TOKEN を環境変数で渡してください。\n例: claude mcp add kyane -e KYANE_URL=https://example.co.jp/yane/kyane.php -e KYANE_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KYANE_URL は https:// で指定してください（合言葉と依頼主の情報が平文で流れるため）。\n");
    exit(1);
}

function ky_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KYANE-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KYANE_URL が kyane.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$en = fn(array $e, string $d) => ['type' => 'string', 'enum' => $e, 'description' => $d];
$items = 'roof（屋根）: hibi_y=割れ・欠け(s/l/d) zure=ずれ・浮き(s/l/d) mune=棟(s/l/d) ame_y=水切りの板金(s/l/d) haisui=排水口・雨どい(s/l/d) koke=色あせ(s/l) noki=軒の裏(s/l/d) setsubi=取り付け(s/d) tori=鳥の巣・飛んできた物(s/d)。wall（外壁）: hibi_k=ひび割れ(s/l) kake=欠け(s/l/d) uki=浮きに見える所(s/l/d) seal=シーリング(s/l) sabi=さび汁・ぬれた跡(s/l) koke noki setsubi。flat（屋上）: bousui=防水の層(s/l) ame_y haisui sabi setsubi tori。bal（ベランダ）: bousui kake seal sabi ame_y haisui setsubi tori';
$T = [
    'summary' => ['概要：建物と面の数、期限を過ぎた・近い・未確認の面、終わっていない直しと確かめ、返事待ち、記録のそろっていない飛行、AI の下書きの数。', $S([])],
    'buildings' => ['建物の一覧（依頼主の名前・構造・点検の間隔・定期報告の対象の聞き取り・期限の数）。連絡先と住所は出さない。', $S([])],
    'faces' => ['1つの建物の面の一覧（屋根・外壁の向き・材料・最後の判定・期限）。', $S(['site_id' => $int('建物の id')], ['site_id'])],
    'face' => ['1つの面の点検の記録、傷みの場所と見比べの履歴、直しと確かめの経過。', $S(['face_id' => $int('面の id')], ['face_id'])],
    'due' => ['点検の期限を過ぎた・近い・未確認の面。', $S(['site_id' => $int('建物の id。省くと全部')])],
    'works' => ['直しと確かめ。初めは終わっていないものだけ。', $S(['site_id' => $int('建物の id。省くと全部'), 'include_done' => ['type' => 'boolean', 'description' => '終わったものも読む']])],
    'flights' => ['飛行の記録（日付・飛ばし方・許可の扱い・そろっていないもの）。操縦者の名前と番号は出さない。飛行日誌の代わりではない。', $S(['site_id' => $int('建物の id。省くと全部')])],
    'report' => ['1つの建物の、期間の報告書の材料（面ごとの点検・傷みの見比べ・終わった直し・残っている対応・写真の枚数）。', $S(['site_id' => $int('建物の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり')], ['site_id', 'from', 'to'])],
    'draft_inspection' => ['点検の記録の下書きを作る。人が台帳の画面で確かめるまで記録にならない。見ていない項目は推し量らず、checks に入れない（未確認のまま残る）。写真だけから、原因・危険か安全か・工事が要るかを決めない。', $S(['face_id' => $int('面の id'), 'done_on' => $str('点検した日（2026-04-01・今日まで）'), 'person' => $str('点検した人'), 'kind' => $en(['teiki', 'irai', 'arashi', 'after'], 'teiki=定期・irai=依頼があったとき・arashi=台風などのあと・after=直したあとの確認'), 'shots' => $str('撮った写真の枚数'),
        'how' => ['type' => 'array', 'description' => '見た方法。ground=地上から pole=高所カメラ drone=ドローン ir=赤外線 hand=手の届く所を近くで tap=たたいた', 'items' => ['type' => 'string', 'enum' => ['ground', 'pole', 'drone', 'ir', 'hand', 'tap']]],
        'checks' => ['type' => 'object', 'description' => '見た項目だけ。none=なし・na=見られない・s=小さい/一部・l=大きい/広い・d=落ちそう/外れかけ。面の種類に合う項目だけを使う。' . $items, 'additionalProperties' => ['type' => 'string', 'enum' => ['none', 'na', 's', 'l', 'd']]],
        'notes' => ['type' => 'object', 'description' => '項目ごとのようす。キーは checks と同じ', 'additionalProperties' => ['type' => 'string']], 'judge' => $en(['keep', 'watch', 'near', 'expert', 'urgent'], 'keep=次の点検まで様子を見る・watch=同じ所をもう一度見る（next_on が要る）・near=近くで確かめる・expert=建築士などに見てもらう・urgent=下に人を近づけず早く知らせる'), 'why' => $str('判定の理由'), 'next_on' => $str('次に見る日'), 'findings' => $str('見えたこと（報告に載る。安全・雨漏りしない・工事をせかす言葉・保険の請求の話は書かない）'), 'by' => $str('下書きを作った者の名前')], ['face_id', 'done_on', 'person', 'kind', 'how', 'checks', 'judge'])],
    'draft_report' => ['報告書の「依頼主へのまとめ」の下書きを作る。人が画面で確かめるまで報告書に入らない。未確認のことを「問題なし」と書かない。工事をすすめる文を書かない。', $S(['site_id' => $int('建物の id'), 'from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり'), 'comment' => $str('まとめ'), 'by' => $str('下書きを作った者の名前')], ['site_id', 'from', 'to', 'comment'])],
    'rules' => ['ドローンの飛行・建物の点検・訪問販売に関わる決まり、確かめる先、条文と公表物の出どころ。', $S([])],
];
$TOOLS = []; $MAP = []; foreach ($T as $k => $x) { $TOOLS[] = ['name' => 'ky_' . $k, 'description' => $x[0], 'inputSchema' => $x[1]]; $MAP['ky_' . $k] = $k; }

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
                'serverInfo' => ['name' => 'kyane', 'version' => '0.1.0'],
                'instructions' => 'Kurage 屋根外壁点検台帳（ドローンなどで建物の屋根と外壁を点検する会社が、面ごとに記録して依頼主に報告する台帳）の窓口です。記録は見えた範囲のことで、建物が安全なこと・雨漏りしないことの証明でも、工事が要るかの判断でもありません。「未確認」「見られない」は傷みが無いという意味ではないので、そのまま伝えてください。工事をせかす言葉、火災保険の請求を勧める言葉は書かないでください。連絡先・住所・操縦者の名前・社内のメモはこの窓口からは出ません。点検の記録と報告書のまとめは下書きだけ作れ、人が画面で確かめるまで記録になりません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = ky_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
