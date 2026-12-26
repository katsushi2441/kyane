<?php
/**
 * Kurage 屋根外壁点検台帳 — 決まりと記録の本体（日付・入力欄・データの置き場・期限・点検と見比べ・飛行の記録・報告の中身・ログイン・画面の部品・写真）。
 * 画面は kyane.php、点検の項目と法令は kyane_seido.php、印刷は kyane_print.php。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/kyane_seido.php';
require __DIR__ . '/kyane_print.php';
define('KY_HOME', PHP_SAPI === 'cli' && !getenv('KY_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KY_HOME . '/kyane_config.php')) require KY_HOME . '/kyane_config.php';
function ky_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
ky_def('KY_ORG_NAME', '株式会社サンプル点検');       // 画面と報告書に出す会社の名前
ky_def('KY_ORG_TEL', '');                            // 報告書に出す電話番号
ky_def('KY_ORG_NOTE', '');                           // 報告書に出す許可の番号・資格など（書いたとおりに出す）
ky_def('KY_SETUP_PASS', '');                         // 最初の1人を登録するときだけ使う合言葉（空のままでは登録できない）
ky_def('KY_DATA_DIR', KY_HOME . '/kyane_data');
ky_def('KY_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
ky_def('KY_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
ky_def('KY_FILE_MAX_MB', 10);
ky_def('KY_BRAND_COLOR', '#a4532f');
const KY_NAME = 'Kurage 屋根外壁点検台帳';
const KY_FIELD_EDIT_DAYS = 7;                        // 現場担当が、自分の記録を直せる日数（それより前は事務が直す）
const KY_PASS_MIN = 10;                              // 合言葉の最低の文字数

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ky_self(): string { return (string)strtok((string)($_SERVER['REQUEST_URI'] ?? '/kyane.php'), '?'); }
function ky_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return ky_self() . ($q ? '?' . http_build_query($q) : ''); }
function ky_https(): bool { return (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && $_SERVER['HTTPS'] !== '') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'; }
function ky_path(): string { return rtrim(str_replace('\\', '/', dirname(ky_self())), '/') . '/'; }
function ky_now(): string { return date('Y-m-d H:i:s'); }
function ky_today(): string { return defined('KY_TODAY') ? KY_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・20260401）。読めない・暦に無い日付は ''。 */
function ky_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    $rng = array(2018 => array('2019-05-01', '9999-12-31'), 1988 => array('1989-01-08', '2019-04-30'), 1925 => array('1926-12-25', '1989-01-07'));
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m)) {
        $b = $era[$m[1]]; $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $b; $mo = (int)$m[3]; $d = (int)$m[4];
        if (!checkdate($mo, $d, $y)) return '';
        $r = sprintf('%04d-%02d-%02d', $y, $mo, $d); return $r >= $rng[$b][0] && $r <= $rng[$b][1] ? $r : '';
    }
    if (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})\s*日?$/u', $s, $m) || preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return $y >= 1900 && checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function ky_ym(string $s): string { return preg_match('/^(\d{4})-(\d{2})$/', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12 && (int)$m[1] >= 2000 ? $s : ''; }
function ky_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function ky_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
/** 月を足す。足した先の月に同じ日が無ければ、その月の最後の日にする。 */
function ky_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[1] * 12 + (int)$m[2] - 1 + $months; $y = intdiv($t, 12); $mo = $t % 12 + 1;
    return sprintf('%04d-%02d-%02d', $y, $mo, min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y))));
}
function ky_month_end(string $ymd): string { return date('Y-m-t', strtotime(substr($ymd, 0, 7) . '-01 12:00')); }
/** 整数の入力（全角も）。読めなければ null。 */
function ky_int(string $s): ?int { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); return preg_match('/^\d{1,5}$/', $s) ? (int)$s : null; }

/** 小数1けたまでの数（広さ・風など）。空は ''、読めなければ null。 */
function ky_num(string $s, float $max): ?string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if ($s === '') return '';
    if (!preg_match('/^\d{1,5}(\.\d)?$/', $s) || (float)$s <= 0 || (float)$s > $max) return null;
    return rtrim(rtrim(sprintf('%.1f', (float)$s), '0'), '.');
}

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し max=数の上限 */
function ky_spec(string $t): array
{
    $no = array('' => '（未確認）'); $every = $no; foreach (ky_every() as $k => $e) $every[$k] = $e[0]; $first = fn(array $a) => array_map(fn($x) => $x[0], $a);
    $open = array('k' => 'open_ok', 'l' => '「安全」「雨漏りしません」などの約束になる言葉を読み直した', 't' => 'check', 'w' => 1, 'help' => '依頼主に出る欄にそれらしい言葉があると、ここに印を付けるまで保存しません。工事をせかす言葉と保険の請求を勧める言葉は、印があっても保存しません');
    $S = array(
        'client' => array(
            array('k' => 'name', 'l' => '依頼主の名前', 'req' => 1, 'ph' => '例：見本工務店', 'w' => 2), array('k' => 'kana', 'l' => 'ふりがな', 'w' => 2),
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $no + ky_client_kinds(), 'w' => 3), array('k' => 'person', 'l' => '窓口の人・役', 'ph' => '例：現場監督・フロント担当', 'w' => 3), array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 2), array('k' => 'address', 'l' => '住所', 'w' => 2),
            array('g' => '契約', 'k' => 'origin', 'l' => '依頼のきっかけ', 't' => 'select', 'o' => $no + ky_origins(), 'w' => 3, 'help' => 'こちらから訪ねたときは、訪問販売の決まりを画面に出します'), array('k' => 'contract_from', 'l' => '契約の始まり', 't' => 'date', 'w' => 3), array('k' => 'contract_to', 'l' => '契約の終わり', 't' => 'date', 'w' => 3),
            array('k' => 'contract', 'l' => '点検の契約の中身（メモ。報告には出ません）', 'ph' => '例：年1回の点検と報告書・写真一式を渡す・工事は含まない', 'w' => 1),
            array('k' => 'note', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1),
        ),
        'site' => array(
            array('k' => 'name', 'l' => '建物の名前', 'req' => 1, 'ph' => '例：見本台マンション', 'w' => 2), array('k' => 'address', 'l' => '住所', 'w' => 2),
            array('k' => 'struct', 'l' => '構造', 't' => 'select', 'o' => $no + ky_structs(), 'w' => 3), array('k' => 'floors', 'l' => '階数', 't' => 'num', 'int' => 1, 'max' => 99, 'w' => 3), array('k' => 'built', 'l' => '建てた年', 'ph' => '例：2005年', 'w' => 3),
            array('g' => '点検', 'k' => 'every', 'l' => '点検の間隔（面ごとに決めないときの値）', 't' => 'select', 'o' => $every, 'w' => 3, 'help' => '依頼主と決めます。空の面は期限が「未確認」と出ます'), array('k' => 'start_on', 'l' => '最初の点検の期限', 't' => 'date', 'w' => 3), array('k' => 'state', 'l' => 'いま', 't' => 'select', 'o' => array('use' => '点検中', 'end' => '終わった'), 'w' => 3),
            array('k' => 'teiki12', 'l' => '建築基準法 第12条の定期報告', 't' => 'select', 'o' => $no + ky_teiki12(), 'w' => 3, 'help' => '持ち主・管理会社から聞いたとおりに。この台帳の点検は、定期報告の代わりになりません'), array('k' => 'agree', 'l' => '飛ばす・立ち入ることの承諾', 'ph' => '例：管理組合の理事長・2026-04-01 に承諾', 'w' => 3), array('k' => 'around', 'l' => '周りへの知らせ', 'ph' => '例：東隣と北隣に前の週に手紙', 'w' => 3),
            array('k' => 'note', 'l' => '現場への連絡（報告・CSV・AI には出ません）', 't' => 'textarea', 'ph' => '例：北側は隣の窓が近い・電線が南の道にある', 'w' => 1),
        ),
        'face' => array(
            array('k' => 'no', 'l' => '面の番号', 'req' => 1, 'ph' => '例：R1・W2', 'w' => 3), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + $first(ky_face_kinds()), 'req' => 1, 'w' => 3), array('k' => 'dir', 'l' => '向き', 't' => 'select', 'o' => $no + ky_dirs(), 'w' => 3),
            array('k' => 'place', 'l' => '場所の目印', 'ph' => '例：2階の屋根・玄関の上', 'w' => 2), array('k' => 'material', 'l' => '材料', 'ph' => '例：スレート・窯業系サイディング・タイル', 'w' => 2),
            array('k' => 'area', 'l' => 'おおよその広さ（m2）', 't' => 'num', 'max' => 50000, 'w' => 3), array('k' => 'painted', 'l' => '前の塗り替え・葺き替え', 'ph' => '例：2016年ごろ塗装', 'w' => 3), array('k' => 'every', 'l' => 'この面の点検の間隔', 't' => 'select', 'o' => array('' => '（建物と同じ）') + $first(ky_every()), 'w' => 3),
            array('g' => 'いま', 'k' => 'state', 'l' => '面の状態', 't' => 'select', 'o' => ky_states(), 'w' => 3), array('k' => 'removed_on', 'l' => '無くなった日', 't' => 'date', 'w' => 3), array('k' => 'removed_why', 'l' => 'その理由', 'w' => 3),
            array('k' => 'note', 'l' => '現場への連絡（報告・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1),
        ),
        'insp' => array(array('k' => 'done_on', 'l' => '点検した日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => ky_insp_kinds(), 'req' => 1, 'w' => 3), array('k' => 'shots', 'l' => 'この面で撮った写真の枚数', 't' => 'num', 'int' => 1, 'max' => 9999, 'w' => 3, 'help' => '報告書に「撮った枚数」と「載せた枚数」を並べて出します')),
        'insp2' => array(
            array('g' => '判定と次にすること', 'k' => 'judge', 'l' => '判定', 't' => 'select', 'o' => array('' => '（選ぶ）') + $first(ky_judges()), 'req' => 1, 'w' => 2), array('k' => 'next_on', 'l' => '次に見る日', 't' => 'date', 'w' => 2, 'help' => '「同じ所をもう一度見る」では必ず入れます。空なら点検の間隔から出します'),
            array('k' => 'why', 'l' => '判定の理由', 't' => 'textarea', 'w' => 1, 'help' => '落ちそうに見える物があるのに「早く知らせる」を選ばないとき、大きな傷みがあるのに「様子を見る」とするとき、浮きに見える所を近くで確かめないときは、理由が要ります'),
            array('k' => 'findings', 'l' => '見えたことの説明（報告に載ります）', 't' => 'textarea', 'w' => 1, 'help' => '見えたことだけを書きます。原因・危険か安全か・工事が要るかは書きません'), array('k' => 'memo', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 'w' => 1), $open,
        ),
        'mark' => array(array('k' => 'kind', 'l' => '傷みの種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + ky_mark_kinds(), 'req' => 1, 'w' => 2), array('k' => 'part', 'l' => '場所の目印', 'ph' => '例：右から3枚目・窓の左下', 'w' => 2)),
        'obs' => array(
            array('k' => 'level', 'l' => '見た目の程度', 't' => 'select', 'o' => array('' => '（選ぶ）') + $first(ky_levels()), 'req' => 1, 'w' => 3), array('k' => 'change', 'l' => '前の回との見比べ', 't' => 'select', 'o' => array('' => '（選ぶ）') + $first(ky_changes()), 'req' => 1, 'w' => 3), array('k' => 'size', 'l' => '大きさ・数', 'ph' => '例：長さ40cmほど・3枚', 'w' => 3),
            array('k' => 'note', 'l' => '見えたこと（報告に載ります）', 't' => 'textarea', 'w' => 1), $open,
        ),
        'work' => array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => array('' => '（選ぶ）') + $first(ky_work_kinds()), 'req' => 1, 'w' => 3), array('k' => 'state', 'l' => '進み具合', 't' => 'select', 'o' => ky_work_states(), 'w' => 3), array('k' => 'plan_on', 'l' => '予定の日', 't' => 'date', 'w' => 3),
            array('k' => 'what', 'l' => 'すること（報告に載ります）', 't' => 'textarea', 'req' => 1, 'w' => 1),
            array('g' => '依頼主とのやりとり', 'k' => 'told_on', 'l' => '依頼主に伝えた日', 't' => 'date', 'w' => 3), array('k' => 'reply', 'l' => '依頼主の返事', 'w' => 3), array('k' => 'contract', 'l' => '工事をする会社（直しのときだけ）', 't' => 'select', 'o' => $no + ky_contracts(), 'w' => 3),
            array('k' => 'lic', 'l' => '工事の契約・資格の確かめ', 'ph' => '例：工事は別の契約書・2026-04-10 に説明', 'w' => 1, 'help' => '点検した会社が工事も請けるときは、点検と別の契約書にしたことと、説明した日を書きます'),
            array('g' => 'したこと', 'k' => 'done_on', 'l' => '終わった日', 't' => 'date', 'w' => 3), array('k' => 'vendor', 'l' => 'した人・頼んだ先', 'w' => 3), array('k' => 'after_on', 'l' => '直したあとを見る日', 't' => 'date', 'w' => 3),
            array('k' => 'result', 'l' => 'したこと・分かったこと（報告に載ります）', 't' => 'textarea', 'w' => 1, 'help' => '「済み」にするには、終わった日とこの欄の両方が要ります'), array('k' => 'memo', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 'w' => 1), $open,
        ),
        'flight' => array(
            array('k' => 'flown_on', 'l' => '飛ばす日・飛ばした日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 't_from', 'l' => '離陸した時刻', 'ph' => '09:10', 'w' => 3), array('k' => 't_to', 'l' => '着陸した時刻', 'ph' => '09:28', 'w' => 3),
            array('k' => 'state', 'l' => 'いま', 't' => 'select', 'o' => ky_flight_states(), 'w' => 3), array('k' => 'pilot', 'l' => '操縦した人', 'w' => 3), array('k' => 'lic_no', 'l' => '技能証明書の番号（あれば）', 'w' => 3),
            array('k' => 'model', 'l' => '機体の種類・型式', 'w' => 3), array('k' => 'reg_no', 'l' => '登録記号', 'ph' => '例：JU から始まる記号', 'w' => 3), array('k' => 'small', 'l' => '100g未満の機体', 't' => 'check', 'w' => 3),
            array('k' => 'place', 'l' => '離着陸の場所と経路', 'ph' => '例：駐車場の角から離陸・建物の南と東の面・敷地の中だけ', 'w' => 1),
            array('g' => '許可・通報', 'k' => 'permit', 'l' => '許可・承認', 't' => 'select', 'o' => $no + ky_permits(), 'w' => 3), array('k' => 'permit_no', 'l' => '許可・承認の番号', 'w' => 3), array('k' => 'permit_to', 'l' => '許可・承認の終わりの日', 't' => 'date', 'w' => 3),
            array('k' => 'plan_no', 'l' => '飛行計画の通報（番号か日時）', 'w' => 3), array('k' => 'control', 'l' => '下に人を入れない措置', 'ph' => '例：補助者2人・カラーコーン', 'w' => 3), array('k' => 'told', 'l' => '建物の人・近所への知らせ', 'ph' => '例：前の週に東隣・北隣へ手紙', 'w' => 3),
            array('g' => 'そのとき', 'k' => 'weather', 'l' => '天気', 'w' => 3), array('k' => 'wind', 'l' => '風（m/秒）', 't' => 'num', 'max' => 60, 'w' => 3), array('k' => 'logbook', 'l' => '飛行日誌に書いた', 't' => 'check', 'w' => 3),
            array('k' => 'event', 'l' => '事故・機体の異常・ひやりとしたこと', 't' => 'select', 'o' => $no + array('no' => 'なかった', 'yes' => 'あった'), 'w' => 3), array('k' => 'event_note', 'l' => 'その中身と、したこと', 'w' => 2),
            array('k' => 'memo', 'l' => '社内のメモ（報告・CSV・AI には出ません）', 'w' => 1),
        ),
    );
    return $S[$t];
}
/** 依頼主に出る欄の言葉の見張り。約束になる言葉は読み直した印（open_ok）で通す。工事をせかす言葉・保険の請求を勧める言葉は通さない。 */
function ky_guard(array $texts, bool $ok): string
{
    foreach ($texts as $l => $t) { $w = ky_pressure((string)$t); if ($w !== '') return '「' . $l . '」に、工事をせかす言葉か、保険・無料で工事を誘う言葉（' . $w . '）があります。点検の記録と報告書には保存しません。見えたことだけを書き、工事と保険のことは依頼主が自分で決められるようにしてください。'; }
    if (!$ok) foreach ($texts as $l => $t) { $w = ky_overclaim((string)$t); if ($w !== '') return '「' . $l . '」に、約束と受け取られる言葉（' . $w . '）があります。写真や見た目の点検では、安全とも、雨漏りしないとも言い切れません。「見えた範囲で、気になる所は見つかりませんでした」のように直すか、読み直した印を付けて、もう一度保存してください。'; }
    return '';
}

/* ================= データの置き場 ================= */
function ky_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KY_DEMO) return $id;
    $c = (string)($_COOKIE['ky_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KY_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('ky_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(ky_self())), '/') . '/', 'secure' => ky_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function ky_dir(): string
{
    $d = KY_DATA_DIR . (KY_DEMO ? '/demo/' . ky_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (KY_DEMO) ky_demo_sweep();
    }
    if (!is_file(KY_DATA_DIR . '/.htaccess')) @file_put_contents(KY_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function ky_rmtree(string $d): void
{
    foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? ky_rmtree($f) : @unlink($f);
    @rmdir($d);
}
function ky_demo_sweep(): void { foreach (glob(KY_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) ky_rmtree($d); }
function ky_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) if (!in_array($f['k'], $have, true)) $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . (in_array($f['t'] ?? 'text', array('check', 'int'), true) ? 'INTEGER NOT NULL DEFAULT 0' : "TEXT NOT NULL DEFAULT ''"));
}
function ky_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = ky_dir() . '/kyane.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA busy_timeout=5000; PRAGMA journal_mode=' . (KY_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    // 使う人。stamp は、合言葉・役割・停止を変えるたびに作り直す印（開いたままの画面を止めるため）
    $db->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL UNIQUE, name TEXT NOT NULL, role TEXT NOT NULL, hash TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, stamp TEXT NOT NULL, last_at TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    ky_ensure_table($db, 'clients', ky_spec('client'), '');
    ky_ensure_table($db, 'sites', ky_spec('site'), 'client_id INTEGER NOT NULL REFERENCES clients(id)');
    ky_ensure_table($db, 'faces', ky_spec('face'), "site_id INTEGER NOT NULL REFERENCES sites(id), below TEXT NOT NULL DEFAULT '[]', x REAL, y REAL");
    ky_ensure_table($db, 'flights', ky_spec('flight'), "site_id INTEGER NOT NULL REFERENCES sites(id), user_id INTEGER, specials TEXT NOT NULL DEFAULT '[]', pre TEXT NOT NULL DEFAULT '[]', once TEXT UNIQUE");
    ky_ensure_table($db, 'insps', array_merge(ky_spec('insp'), ky_spec('insp2')), "face_id INTEGER NOT NULL REFERENCES faces(id), flight_id INTEGER, how TEXT NOT NULL DEFAULT '[]', user_id INTEGER, person TEXT NOT NULL DEFAULT '', checks TEXT NOT NULL DEFAULT '{}', notes TEXT NOT NULL DEFAULT '{}', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', once TEXT UNIQUE");
    // 傷みの場所（点検をまたいで残る）と、点検の回ごとの観察
    ky_ensure_table($db, 'marks', ky_spec('mark'), "face_id INTEGER NOT NULL REFERENCES faces(id), no TEXT NOT NULL, x REAL, y REAL, state TEXT NOT NULL DEFAULT 'open'");
    ky_ensure_table($db, 'obs', ky_spec('obs'), 'mark_id INTEGER NOT NULL REFERENCES marks(id), insp_id INTEGER NOT NULL REFERENCES insps(id), UNIQUE(mark_id, insp_id)');
    ky_ensure_table($db, 'works', ky_spec('work'), 'face_id INTEGER NOT NULL REFERENCES faces(id), insp_id INTEGER, once TEXT UNIQUE');
    $db->exec("CREATE TABLE IF NOT EXISTS reports (id INTEGER PRIMARY KEY AUTOINCREMENT, site_id INTEGER NOT NULL REFERENCES sites(id), d_from TEXT NOT NULL, d_to TEXT NOT NULL, comment TEXT NOT NULL DEFAULT '', draft TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT '', sent_on TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(site_id, d_from, d_to))");
    $db->exec("CREATE TABLE IF NOT EXISTS files (id INTEGER PRIMARY KEY AUTOINCREMENT, owner TEXT NOT NULL, owner_id INTEGER NOT NULL, name TEXT NOT NULL, path TEXT NOT NULL, mime TEXT NOT NULL DEFAULT '', size INTEGER NOT NULL DEFAULT 0, caption TEXT NOT NULL DEFAULT '', pub INTEGER NOT NULL DEFAULT 0, masked INTEGER NOT NULL DEFAULT 0, created_at TEXT, updated_at TEXT)");
    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS t_no ON faces(site_id, no); CREATE INDEX IF NOT EXISTS s_c ON sites(client_id); CREATE INDEX IF NOT EXISTS i_t ON insps(face_id, done_on); CREATE INDEX IF NOT EXISTS w_t ON works(face_id, state); CREATE INDEX IF NOT EXISTS m_f ON marks(face_id); CREATE INDEX IF NOT EXISTS fl_s ON flights(site_id, flown_on); CREATE INDEX IF NOT EXISTS f_o ON files(owner, owner_id)');
    if ($new && KY_DEMO) ky_demo_seed($db);
    if (KY_DEMO) @touch(ky_dir());
    return $db;
}
function ky_one(string $sql, array $a = array()): ?array { $s = ky_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function ky_all(string $sql, array $a = array()): array { $s = ky_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function ky_exec(string $sql, array $a = array()): void { ky_db()->prepare($sql)->execute($a); }
function ky_count(string $sql, array $a = array()): int { return (int)array_values(ky_one($sql, $a) ?? array(0))[0]; }
function ky_set(string $k, ?string $v = null): string
{
    if ($v !== null) { ky_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(ky_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
function ky_insert(string $table, array $v): int
{
    $v += array('created_at' => ky_now(), 'updated_at' => ky_now());
    ky_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)ky_db()->lastInsertId();
}
function ky_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = ky_now();
    ky_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function ky_get(string $table, int $id): ?array { return $id ? ky_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }

/** 「近い」とみる日数（会社で決める値。法令の値ではない）。戻り値 [初めの値, 下限, 上限, 見出し]。 */
function ky_soon_spec(): array { return array('insp' => array(45, 1, 180, '点検の期限が「近い」とみる日数'), 'contract' => array(60, 1, 180, '契約の終わりが「近い」とみる日数'), 'reply' => array(14, 1, 120, '依頼主の返事を「待ちすぎ」とみる日数'), 'permit' => array(30, 1, 120, '飛行の許可・承認の終わりが「近い」とみる日数')); }
function ky_soon(string $what): int { [$d, $lo, $hi] = ky_soon_spec()[$what]; $v = (int)ky_set('soon_' . $what); return $v >= $lo && $v <= $hi ? $v : $d; }

/* ================= 面・点検・期限 ================= */
const KY_FSQL = 'SELECT t.*, s.name sname, s.address saddress, s.every severy, s.start_on, s.state sstate, s.client_id, c.name cname, c.kind ckind FROM faces t JOIN sites s ON s.id = t.site_id JOIN clients c ON c.id = s.client_id';
/** 番号の順（数字は数として並べる）。 */
function ky_no_sort(array &$a): void { usort($a, fn($x, $y) => (int)$x['site_id'] <=> (int)$y['site_id'] ?: strnatcmp((string)$x['no'], (string)$y['no'])); }
function ky_faces(int $site = 0, bool $live = false): array
{
    $a = ky_all(KY_FSQL . ' WHERE 1=1' . ($site ? ' AND t.site_id = ' . $site : '') . ($live ? " AND t.state = 'live' AND s.state = 'use'" : '')); ky_no_sort($a); return $a;
}
function ky_face(int $id): ?array { return $id ? ky_one(KY_FSQL . ' WHERE t.id = ?', array($id)) : null; }
function ky_fname(array $t): string { return $t['no'] . ' ' . (ky_face_kinds()[$t['kind']][0] ?? '面') . ($t['dir'] !== '' ? '（' . ky_dirs()[$t['dir']] . '）' : ''); }
function ky_json(string $s): array { $a = json_decode($s, true); return is_array($a) ? $a : array(); }
function ky_last_insp(int $fid, string $before = '', int $not = 0): ?array { return ky_one("SELECT * FROM insps WHERE face_id = ? AND status = ''" . ($before !== '' ? ' AND done_on <= ?' : '') . ($not ? ' AND id <> ' . $not : '') . ' ORDER BY done_on DESC, id DESC LIMIT 1', $before !== '' ? array($fid, $before) : array($fid)); }
/**
 * 次に見る期限。st=over|near|ok|unknown（未確認）|na（面が無い・点検が終わった）。
 * 定期の点検の間隔から出した日と、最後の記録の「次に見る日」のうち、早いほう。依頼・台風のあと・直したあとの記録では、定期の期限は進まない。
 */
function ky_due(array $t): array
{
    if ($t['state'] !== 'live') return array('st' => 'na', 'date' => '', 'last' => '', 'why' => ky_states()[$t['state']] ?? '');
    if (($t['sstate'] ?? 'use') !== 'use') return array('st' => 'na', 'date' => '', 'last' => '', 'why' => '点検は終わった');
    $id = (int)$t['id']; $last = (string)(ky_one("SELECT MAX(done_on) d FROM insps WHERE face_id = ? AND status = '' AND kind = 'teiki'", array($id))['d'] ?? ''); $e = ky_every()[$t['every'] !== '' ? $t['every'] : $t['severy']] ?? null;
    $a = $last !== '' ? ($e ? ky_add_months($last, $e[1]) : '') : (string)$t['start_on']; $why = ($e ? $e[0] . '・' : '') . ($last !== '' ? '前の定期の点検 ' . $last : '最初の点検');
    $n = ky_last_insp($id); $b = (string)($n['next_on'] ?? ''); $any = (string)($n['done_on'] ?? '');
    if ($b !== '' && ($a === '' || $b < $a)) { $a = $b; $why = $any . ' の点検で決めた日（' . (ky_judges()[$n['judge']][0] ?? '') . '）'; }
    if ($a === '') return array('st' => 'unknown', 'date' => '', 'last' => $any, 'why' => $e ? '前の定期の点検も、最初の期限も入っていない' : '点検の間隔が未入力');
    $d = ky_days(ky_today(), $a); return array('st' => $d < 0 ? 'over' : ($d <= ky_soon('insp') ? 'near' : 'ok'), 'date' => $a, 'last' => $any, 'why' => $why);
}
/** 点検の中身を数える。出すのは面の種類に合う項目だけ。押していない項目は「未確認」で、所見なしに数えない。 */
function ky_result(array $v, string $fkind): array
{
    $ck = ky_json((string)$v['checks']); $o = array('found' => array(), 'none' => array(), 'na' => array(), 'blank' => array(), 'top' => ''); $w = array('' => 0, 's' => 1, 'l' => 2, 'd' => 3);
    foreach (ky_items_of($fkind) as $k => $x) {
        $m = (string)($ck[$k] ?? '');
        if (isset($x['c'][$m])) { $o['found'][$k] = $x['t'] . '：' . $x['c'][$m]; if ($w[$m] > $w[$o['top']]) $o['top'] = $m; }
        elseif ($m === 'none') $o['none'][] = $x['t']; elseif ($m === 'na') $o['na'][] = $x['t']; else $o['blank'][] = $x['t'];
    }
    $r = array_filter(array($o['na'] ? '見られない ' . count($o['na']) : '', $o['blank'] ? '未確認 ' . count($o['blank']) : '')); $tail = $r ? '（' . implode('・', $r) . '）' : '';
    $o['text'] = $o['found'] ? '傷み ' . count($o['found']) . ' 項目' . $tail : ($o['none'] ? '見た ' . count($o['none']) . ' 項目に傷みなし' . $tail : '未確認' . $tail);
    $o['st'] = $o['top'] === 'd' ? 'over' : ($o['top'] === 'l' ? 'ng' : ($o['found'] ? 'near' : ($r ? 'unknown' : 'ok')));
    return $o;
}
/** 送られた所見とひとことを読む。その面で出していない項目と、知らない値は捨てる。 */
function ky_read_checks($ck, $nt, string $fkind): array
{
    $c = array(); $n = array();
    foreach (ky_items_of($fkind) as $k => $x) { $m = is_array($ck) ? ($ck[$k] ?? '') : ''; if (is_string($m) && ($m === 'none' || $m === 'na' || isset($x['c'][$m]))) $c[$k] = $m; $t = is_array($nt) ? ($nt[$k] ?? '') : ''; if (is_string($t) && trim($t) !== '') $n[$k] = mb_substr(trim(mb_scrub($t, 'UTF-8')), 0, 600); }
    return array('checks' => (string)json_encode((object)$c), 'notes' => (string)json_encode((object)$n, JSON_UNESCAPED_UNICODE));
}
/** 複数選ぶ欄（見た方法・下にあるもの・飛ばし方・確認）を読む。 */
function ky_read_multi($in, array $opt): string { return (string)json_encode(array_values(array_intersect(array_keys($opt), is_array($in) ? array_filter($in, 'is_string') : array()))); }
function ky_multi_text(string $json, array $opt, string $sep = '・'): string { return implode($sep, array_filter(array_map(fn($k) => is_array($opt[$k] ?? '') ? $opt[$k][0] : ($opt[$k] ?? ''), ky_json($json)))); }
/** 点検の記録の確かめ。戻り値はエラーの言葉。 */
function ky_check_insp(array $v, array $t): string
{
    if ($v['done_on'] > ky_today()) return '点検した日が、今日より後になっています。';
    if ($t['removed_on'] !== '' && $v['done_on'] > $t['removed_on']) return 'この面は ' . $t['removed_on'] . ' に無くなっています。点検した日を確かめてください。';
    $r = ky_result($v, $t['kind']); $j = $v['judge']; $why = trim($v['why']) !== ''; $how = ky_json($v['how']); $ck = ky_json($v['checks']);
    if (!$how) return 'どうやって見たか（地上から・高所カメラ・ドローンなど）を、1つ以上選んでください。';
    if (!$r['found'] && !$r['none'] && !$r['na']) return '点検の項目が1つも選ばれていません。見た項目を選んでください。';
    if ((int)$v['flight_id']) { $f = ky_get('flights', (int)$v['flight_id']); if (!$f || (int)$f['site_id'] !== (int)$t['site_id']) return 'この建物の飛行の記録ではありません。'; if ($f['state'] !== 'done') return 'つなげる飛行の記録が「飛ばした」になっていません。先に飛行の記録を直してください。'; if ($f['flown_on'] !== $v['done_on']) return '飛行の記録の日（' . $f['flown_on'] . '）と、点検した日が違います。'; if (!in_array('drone', $how, true) && !in_array('ir', $how, true)) return '飛行の記録を選んだときは、見た方法に「ドローンのカメラ」か「赤外線のカメラ」も選んでください。'; }
    if ($v['next_on'] !== '' && $v['next_on'] <= $v['done_on']) return '「次に見る日」は、点検した日より後の日付で入れてください。';
    if ($j === 'watch' && $v['next_on'] === '') return '「同じ所をもう一度見る」のときは、次に見る日を入れてください。';
    if ($r['top'] === 'd' && $j !== 'urgent' && !$why) return '落ちそう・外れかけに見える所があります。「下に人を近づけず、早く知らせる」を選ぶか、そうしない理由を「判定の理由」に書いてください。';
    if (isset($r['found']['uki']) && in_array($j, array('keep', 'watch'), true) && !array_intersect(array('hand', 'tap'), $how) && !$why) return '外壁の浮きは、写真では決められません。「近くで確かめる」を選ぶか、そうしない理由を「判定の理由」に書いてください。';
    if ($r['top'] === 'l' && $j === 'keep' && !$why) return '大きい・広い傷みがあるのに「次の点検まで様子を見る」になっています。理由を「判定の理由」に書いてください。';
    if ($j === 'keep' && !$r['found'] && !$r['none'] && !$why) return '見られた項目が1つもありません。近くで確かめるか、次に見る日を決めてください。様子を見るときは、理由を「判定の理由」に書いてください。';
    $x = array('見えたことの説明' => $v['findings'], '判定の理由' => $v['why']); foreach (ky_json($v['notes']) as $k => $s) $x[ky_items()[$k]['t']] = $s;
    return ky_guard($x, (bool)(int)$v['open_ok']);
}
/** 判定から、直しと確かめの行を作る。同じ種類でまだ終わっていない行があれば、新しく作らない。「工事」の行は自動では作らない。 */
function ky_sync_work(int $iid): string
{
    $v = ky_get('insps', $iid); if (!$v || $v['status'] !== '') return ''; $fid = (int)$v['face_id']; $t = ky_face($fid); $r = ky_result($v, $t['kind']); $j = $v['judge'];
    $kind = array('near' => 'chikaku', 'expert' => 'expert', 'urgent' => 'oukyu')[$j] ?? ''; $mine = ky_one('SELECT * FROM works WHERE insp_id = ?', array($iid));
    if ($mine && $mine['kind'] !== $kind) { if (ky_work_touched($mine)) return '前の判定で作った「' . ky_work_kinds()[$mine['kind']][0] . '」は、やりとりの記録が入っているので残しています。'; ky_delete_files('work', (int)$mine['id']); ky_exec('DELETE FROM works WHERE id = ?', array((int)$mine['id'])); $mine = null; }
    if ($kind === '') return '';
    $nt = ky_json((string)$v['notes']); foreach ($r['found'] as $k => $x) if (isset($nt[$k])) $r['found'][$k] = $x . '（' . $nt[$k] . '）'; $what = $r['found'] ? implode('、', $r['found']) : (string)$v['why']; if ($what === '') $what = ky_judges()[$j][0];
    if ($mine) { if (!ky_work_touched($mine)) ky_update('works', (int)$mine['id'], array('what' => $what, 'open_ok' => (int)$v['open_ok'])); return ''; }
    $o = ky_one("SELECT * FROM works WHERE face_id = ? AND kind = ? AND state IN ('plan', 'asked', 'ok')", array($fid, $kind)); if ($o) return '「' . ky_work_kinds()[$kind][0] . '」は、まだ終わっていない行があるので、新しく作っていません。';
    ky_insert('works', array('face_id' => $fid, 'insp_id' => $iid, 'kind' => $kind, 'state' => 'plan', 'what' => $what, 'open_ok' => (int)$v['open_ok'])); return '「直しと確かめ」に「' . ky_work_kinds()[$kind][0] . '」を足しました。';
}

/* ================= 傷みの場所と見比べ ================= */
/** 面の傷みの場所。last=いちばん新しい観察（点検した日つき）。 */
function ky_marks(int $fid): array
{
    $a = ky_all('SELECT * FROM marks WHERE face_id = ? ORDER BY CAST(no AS INTEGER), id', array($fid)); foreach ($a as &$m) $m['last'] = ky_one("SELECT o.*, i.done_on FROM obs o JOIN insps i ON i.id = o.insp_id WHERE o.mark_id = ? ORDER BY i.done_on DESC, i.id DESC LIMIT 1", array((int)$m['id'])); return $a;
}
/** その場所の観察を、古い順に。 */
function ky_obs_list(int $mid): array { return ky_all('SELECT o.*, i.done_on, i.person, i.how FROM obs o JOIN insps i ON i.id = o.insp_id WHERE o.mark_id = ? ORDER BY i.done_on, i.id', array($mid)); }
/** その点検より前の観察のうち、いちばん新しいもの。 */
function ky_obs_prev(int $mid, array $v): ?array { return ky_one('SELECT o.*, i.done_on FROM obs o JOIN insps i ON i.id = o.insp_id WHERE o.mark_id = ? AND (i.done_on < ? OR (i.done_on = ? AND i.id < ?)) ORDER BY i.done_on DESC, i.id DESC LIMIT 1', array($mid, $v['done_on'], $v['done_on'], (int)$v['id'])); }
function ky_mname(array $m): string { return '場所' . $m['no'] . ' ' . (ky_mark_kinds()[$m['kind']] ?? ''); }
/** 「直っている」が最後の観察なら、直した場所にする。観察が1つも無くなった場所は消す。 */
function ky_mark_sync(int $mid): void { $o = ky_one('SELECT o.change FROM obs o JOIN insps i ON i.id = o.insp_id WHERE o.mark_id = ? ORDER BY i.done_on DESC, i.id DESC LIMIT 1', array($mid)); if (!$o) ky_exec('DELETE FROM marks WHERE id = ?', array($mid)); else ky_update('marks', $mid, array('state' => $o['change'] === 'fixed' ? 'fixed' : 'open')); }
/**
 * 点検の回に、傷みの場所の観察を入れる。$mid=0 なら新しい場所。戻り値 [場所の番号, 観察の番号, エラー]。
 * 前の観察が無い場所は「初めて記録」に、ある場所は「初めて」にできない。
 */
function ky_obs_save(array $v, int $mid, array $mark, array $obs, $x, $y): array
{
    $fid = (int)$v['face_id']; if ($v['status'] !== '') return array(0, 0, '下書きの点検には、場所を入れられません。先に確かめて記録にしてください。'); $m = $mid ? ky_get('marks', $mid) : null; if ($mid && (!$m || (int)$m['face_id'] !== $fid)) return array(0, 0, 'この面の場所ではありません。');
    $e = ky_guard(array('見えたこと' => $obs['note'], '場所の目印' => $mark['part'], '大きさ・数' => $obs['size']), (bool)(int)$obs['open_ok']); if ($e !== '') return array(0, 0, $e);
    $prev = $m ? ky_obs_prev($mid, $v) : null;
    if (!$prev && $obs['change'] !== 'first') return array(0, 0, 'この回より前の記録が無い場所です。見比べは「初めて記録」にしてください。'); if ($prev && $obs['change'] === 'first') return array(0, 0, $prev['done_on'] . ' の記録があります。前と見比べて選んでください（分からなければ「比べられない」）。');
    if ($obs['change'] === 'fixed' && $obs['level'] !== 'none') return array(0, 0, '「直っている」ときは、程度を「見当たらない」にしてください。'); if ($obs['level'] === 'none' && !in_array($obs['change'], array('fixed', 'cant'), true)) return array(0, 0, '「見当たらない」ときは、見比べを「直っている」か「比べられない」にしてください。');
    if (!$m) { if (!is_numeric($x) || !is_numeric($y) || $x < 0 || $x > 100 || $y < 0 || $y > 100) return array(0, 0, '面の写真の上で、傷みの場所を押してください。'); $no = (int)(ky_one('SELECT MAX(CAST(no AS INTEGER)) n FROM marks WHERE face_id = ?', array($fid))['n'] ?? 0) + 1; $mid = ky_insert('marks', $mark + array('face_id' => $fid, 'no' => (string)$no, 'x' => round((float)$x, 3), 'y' => round((float)$y, 3), 'state' => 'open')); }
    else ky_update('marks', $mid, $mark);
    $o = ky_one('SELECT id FROM obs WHERE mark_id = ? AND insp_id = ?', array($mid, (int)$v['id'])); if ($o) { $oid = (int)$o['id']; ky_update('obs', $oid, $obs); } else $oid = ky_insert('obs', $obs + array('mark_id' => $mid, 'insp_id' => (int)$v['id'])); ky_mark_sync($mid); return array($mid, $oid, '');
}
/** 1回の観察を消す。 */
function ky_obs_delete(int $oid): void { $o = ky_get('obs', $oid); if (!$o) return; ky_delete_files('obs', $oid); ky_exec('DELETE FROM obs WHERE id = ?', array($oid)); ky_mark_sync((int)$o['mark_id']); }
/** 点検を消す。観察・写真と、手を付けていない「直しと確かめ」も消す。戻り値はエラーの言葉。 */
function ky_insp_delete(int $id): string
{
    if (array_filter(ky_all('SELECT * FROM works WHERE insp_id = ?', array($id)), 'ky_work_touched')) return 'この点検から作った「直しと確かめ」に、やりとりの記録が入っているので消せません。';
    foreach (ky_all('SELECT id FROM obs WHERE insp_id = ?', array($id)) as $o) ky_obs_delete((int)$o['id']); foreach (ky_all('SELECT id FROM works WHERE insp_id = ?', array($id)) as $w) { ky_delete_files('work', (int)$w['id']); ky_exec('DELETE FROM works WHERE id = ?', array((int)$w['id'])); } ky_delete_files('insp', $id); ky_exec('DELETE FROM insps WHERE id = ?', array($id)); return '';
}

/* ================= 直しと確かめ ================= */
function ky_work_touched(array $w): bool { if ($w['state'] !== 'plan') return true; foreach (array('told_on', 'reply', 'plan_on', 'done_on', 'vendor', 'result', 'memo', 'lic', 'contract', 'after_on') as $k) if ((string)$w[$k] !== '') return true; return ky_count("SELECT COUNT(*) FROM files WHERE owner = 'work' AND owner_id = ?", array((int)$w['id'])) > 0; }
function ky_work_open(array $w): bool { return in_array($w['state'], array('plan', 'asked', 'ok'), true); }
function ky_works(int $site = 0, int $face = 0, bool $open = true): array
{
    return ky_all("SELECT w.*, t.no, t.kind fkind, t.dir, t.place, t.site_id, s.name sname, s.client_id, c.name cname FROM works w JOIN faces t ON t.id = w.face_id JOIN sites s ON s.id = t.site_id JOIN clients c ON c.id = s.client_id WHERE 1=1" . ($site ? ' AND t.site_id = ' . $site : '') . ($face ? ' AND w.face_id = ' . $face : '') . ($open ? " AND w.state IN ('plan', 'asked', 'ok')" : '') . " ORDER BY CASE WHEN w.state IN ('plan', 'asked', 'ok') THEN 0 ELSE 1 END, CASE w.kind WHEN 'oukyu' THEN 0 WHEN 'expert' THEN 1 WHEN 'chikaku' THEN 2 ELSE 3 END, w.done_on DESC, w.id");
}
/** 直しの行には、種類の列が2つある（直しの種類 kind・面の種類 fkind）。面の名前を出すときに使う。 */
function ky_wfname(array $w): string { return ky_fname(array('no' => $w['no'], 'kind' => $w['fkind'], 'dir' => $w['dir'])); }
function ky_check_work(array $v): string
{
    foreach (array('told_on' => '依頼主に伝えた日', 'done_on' => '終わった日') as $k => $l) if ($v[$k] !== '' && $v[$k] > ky_today()) return $l . 'が、今日より後になっています（これからの予定は「予定の日」へ）。';
    if ($v['state'] === 'asked' && $v['told_on'] === '') return '「返事待ち」にするときは、依頼主に伝えた日を入れてください。';
    if ($v['state'] === 'done' && ($v['done_on'] === '' || trim($v['result']) === '')) return '「済み」にするには、終わった日と、したこと・分かったことの両方を入れてください。';
    if ($v['state'] !== 'done' && $v['done_on'] !== '') return '終わった日が入っています。進み具合を「済み」にしてください。';
    if ($v['state'] === 'no' && trim($v['reply']) === '' && trim($v['result']) === '') return '「しない」にするときは、依頼主の返事か、理由を書いてください。';
    if ($v['contract'] !== '' && $v['kind'] !== 'naosu') return '「工事をする会社」は、種類が「直し（工事）」のときだけ選んでください。';
    if ($v['kind'] === 'naosu' && in_array($v['state'], array('ok', 'done'), true)) {
        if ($v['told_on'] === '' || trim($v['reply']) === '') return '直し（工事）を決めるには、依頼主に伝えた日と、依頼主の返事の両方が要ります。'; if ($v['contract'] === '') return '「工事をする会社」が、依頼主の選んだ会社か、点検した会社かを選んでください。';
        if ($v['contract'] === 'own' && trim($v['lic']) === '') return '点検した会社が工事も請けるときは、点検と別の契約書にしたことと、説明した日を「工事の契約・資格の確かめ」に書いてください。';
    }
    if ($v['after_on'] !== '' && $v['done_on'] !== '' && $v['after_on'] < $v['done_on']) return '「直したあとを見る日」が、終わった日より前になっています。';
    return ky_guard(array('すること' => $v['what'], 'したこと・分かったこと' => $v['result']), (bool)(int)$v['open_ok']);
}

/* ================= 飛行の記録 ================= */
function ky_flights(int $site = 0, string $from = '', string $to = ''): array { return ky_all('SELECT f.*, s.name sname, (SELECT COUNT(*) FROM insps i WHERE i.flight_id = f.id) used FROM flights f JOIN sites s ON s.id = f.site_id WHERE 1=1' . ($site ? ' AND f.site_id = ' . $site : '') . ($from !== '' ? ' AND f.flown_on BETWEEN ? AND ?' : '') . ' ORDER BY f.flown_on DESC, f.t_from DESC, f.id DESC LIMIT 500', $from !== '' ? array($from, $to) : array()); }
/** 時刻の入力（9:10・0910・9時10分）を 09:10 にする。読めなければ null。 */
function ky_time(string $s): ?string { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if ($s === '') return ''; return (preg_match('/^(\d{1,2})[:時](\d{1,2})分?$/u', $s, $m) || preg_match('/^(\d{2})(\d{2})$/', $s, $m)) && (int)$m[1] < 24 && (int)$m[2] < 60 ? sprintf('%02d:%02d', $m[1], $m[2]) : null; }
/** 入れられない食い違い。起きたことはそのまま残せるように、そろっていないだけのものは ky_flight_gaps で知らせる。 */
function ky_check_flight(array &$v): string
{
    foreach (array('t_from' => '離陸した時刻', 't_to' => '着陸した時刻') as $k => $l) { $x = ky_time($v[$k]); if ($x === null) return $l . 'は 09:10 のように入れてください。'; $v[$k] = $x; } if ($v['t_from'] !== '' && $v['t_to'] !== '' && $v['t_to'] < $v['t_from']) return '着陸した時刻が、離陸した時刻より前になっています。';
    if ($v['state'] === 'done' && $v['flown_on'] > ky_today()) return '「飛ばした」の日が、今日より後になっています。';
    $sp = ky_json($v['specials']); if ($sp && $v['permit'] === 'none') return '「' . ky_specials()[$sp[0]][0] . '」は特定飛行に当たる飛ばし方です。許可・承認の欄を「特定飛行に当たらない」にはできません。';
    if (!$sp && in_array($v['permit'], array('has', 'cert'), true)) return '許可・承認の要る飛ばし方（人口集中地区・30m以内など）を選んでください。'; if ($v['event'] === 'yes' && trim($v['event_note']) === '') return '事故や異常があったときは、その中身と、したことを書いてください。';
    return '';
}
/** 飛行の記録で、まだそろっていないもの。飛ばす前なら「飛ばす前にそろえる」、飛ばしたあとなら「抜けている」。 */
function ky_flight_gaps(array $f): array
{
    if ($f['state'] === 'stop') return array(); $o = array(); $sp = ky_json($f['specials']); $toku = $sp && $f['permit'] !== 'tether'; $done = $f['state'] === 'done';
    if ($f['pilot'] === '') $o[] = '操縦した人'; if ($f['reg_no'] === '' && !(int)$f['small']) $o[] = '登録記号（100g以上の機体は登録が要る）'; if ($f['permit'] === '') $o[] = '許可・承認が要る飛行かどうか';
    if ($f['permit'] === 'has') { if ($f['permit_no'] === '') $o[] = '許可・承認の番号'; if ($f['permit_to'] === '') $o[] = '許可・承認の終わりの日'; elseif ($f['permit_to'] < $f['flown_on']) $o[] = '飛ばす日が、許可・承認の終わりの日（' . $f['permit_to'] . '）を過ぎている'; } if ($f['permit'] === 'cert' && $f['lic_no'] === '') $o[] = '技能証明書の番号';
    if ($toku && $f['plan_no'] === '') $o[] = '飛行計画の通報'; if ($toku && $f['control'] === '') $o[] = '下に人を入れない措置'; if ($f['told'] === '') $o[] = '建物の人・近所への知らせ';
    $pre = count(ky_prechecks()) - count(ky_json($f['pre'])); if ($pre) $o[] = '飛ばす前の確認（残り ' . $pre . '）'; if ($done && $toku && !(int)$f['logbook']) $o[] = '飛行日誌への記載'; if ($done && ($f['t_from'] === '' || $f['t_to'] === '')) $o[] = '離着陸の時刻'; if ($done && $f['event'] === '') $o[] = '事故・異常があったかどうか';
    return $o;
}

/* ================= 報告書 ================= */
/** 期間の報告の中身。面ごとに、期間の中のいちばん新しい点検、傷みの場所の見比べ、期間に終わった直し、いま残っている対応。点検していない面は「この期間は点検していない」。 */
function ky_report_data(int $site, string $from, string $to): array
{
    $o = array('faces' => array(), 'seen' => 0, 'judge' => array_fill_keys(array_keys(ky_judges()), 0), 'blank' => 0, 'shots' => 0, 'shots_un' => 0, 'pub' => 0, 'held' => 0, 'flights' => array_values(array_filter(array_reverse(ky_flights($site, $from, $to)), fn($f) => $f['state'] === 'done')), 'report' => ky_one('SELECT * FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to)));
    foreach (ky_faces($site) as $t) {
        $id = (int)$t['id']; $vs = ky_all("SELECT * FROM insps WHERE face_id = ? AND status = '' AND done_on BETWEEN ? AND ? ORDER BY done_on DESC, id DESC", array($id, $from, $to)); $all = ky_works(0, $id, false);
        $done = array_values(array_filter($all, fn($w) => $w['state'] === 'done' && $w['done_on'] >= $from && $w['done_on'] <= $to)); $open = array_values(array_filter($all, 'ky_work_open'));
        if ($t['state'] !== 'live' && !$vs && !$done && !($t['removed_on'] >= $from && $t['removed_on'] <= $to)) continue;
        $v = $vs[0] ?? null; $r = $v ? ky_result($v, $t['kind']) : null; $marks = array(); if ($v) { $o['seen']++; $o['judge'][$v['judge']]++; $o['blank'] += count($r['blank']) + count($r['na']); }
        foreach ($vs as $x) { if ($x['shots'] === '') $o['shots_un']++; else $o['shots'] += (int)$x['shots']; }
        foreach (ky_marks($id) as $m) { $now = ky_one("SELECT o.*, i.done_on, i.id iid FROM obs o JOIN insps i ON i.id = o.insp_id WHERE o.mark_id = ? AND i.done_on BETWEEN ? AND ? ORDER BY i.done_on DESC, i.id DESC LIMIT 1", array((int)$m['id'], $from, $to)); $pv = $now ? ky_obs_prev((int)$m['id'], array('done_on' => $now['done_on'], 'id' => $now['iid'])) : ky_obs_prev((int)$m['id'], array('done_on' => $from, 'id' => 0)); if ($now || ($pv && $v && $m['state'] === 'open')) $marks[] = array('m' => $m, 'now' => $now, 'prev' => $pv); }
        foreach (ky_photos($t, $from, $to) as $f) $o[(int)$f['pub'] ? 'pub' : 'held']++;
        $o['faces'][] = array('t' => $t, 'v' => $v, 'r' => $r, 'n' => count($vs), 'vs' => $vs, 'marks' => $marks, 'done' => $done, 'open' => $open, 'prev' => $v ? ky_one("SELECT * FROM insps WHERE face_id = ? AND status = '' AND (done_on < ? OR (done_on = ? AND id < ?)) ORDER BY done_on DESC, id DESC LIMIT 1", array($id, $v['done_on'], $v['done_on'], (int)$v['id'])) : null);
    }
    return $o;
}
/** その面の、期間の写真（点検・傷みの場所・終わった直し）。day=撮った日、what=何の写真か。 */
function ky_photos(array $t, string $from, string $to): array
{
    $id = (int)$t['id']; $a = array($id, $from, $to);
    return array_merge(ky_all("SELECT f.*, i.done_on day, '点検' what FROM files f JOIN insps i ON f.owner = 'insp' AND i.id = f.owner_id WHERE i.face_id = ? AND i.status = '' AND i.done_on BETWEEN ? AND ? ORDER BY f.id", $a), ky_all("SELECT f.*, i.done_on day, '場所' || m.no what FROM files f JOIN obs o ON f.owner = 'obs' AND o.id = f.owner_id JOIN insps i ON i.id = o.insp_id JOIN marks m ON m.id = o.mark_id WHERE i.face_id = ? AND i.done_on BETWEEN ? AND ? ORDER BY f.id", $a), ky_all("SELECT f.*, w.done_on day, '直しと確かめ' what FROM files f JOIN works w ON f.owner = 'work' AND w.id = f.owner_id WHERE w.face_id = ? AND w.state = 'done' AND w.done_on BETWEEN ? AND ? AND f.mime = 'image/jpeg' ORDER BY f.id", $a));
}
function ky_report_save(int $site, string $from, string $to, array $v): void { $r = ky_one('SELECT id FROM reports WHERE site_id = ? AND d_from = ? AND d_to = ?', array($site, $from, $to)); $r ? ky_update('reports', (int)$r['id'], $v) : ky_insert('reports', array('site_id' => $site, 'd_from' => $from, 'd_to' => $to) + $v); }
/** 報告の期間。初めは、いちばん新しい点検の月の1日から末日まで。 */
function ky_report_range(int $site): array
{
    $f = ky_date(is_string($_GET['from'] ?? '') ? ($_GET['from'] ?? '') : ''); $t = ky_date(is_string($_GET['to'] ?? '') ? ($_GET['to'] ?? '') : '');
    if ($f !== '' && $t !== '' && $f <= $t) return array($f, $t);
    $m = (string)(ky_one("SELECT MAX(i.done_on) d FROM insps i JOIN faces t ON t.id = i.face_id WHERE t.site_id = ? AND i.status = ''", array($site))['d'] ?? ''); return array(substr($m !== '' ? $m : ky_today(), 0, 7) . '-01', ky_month_end($m !== '' ? $m : ky_today()));
}
/** ZIP に1つ足す（縮めずに入れる。サーバーに ZIP の部品が無くても動く）。$z は array('f' => 書き先, 'c' => 目次, 'n' => 数)。 */
function ky_zip_add(array &$z, string $name, string $data): void
{
    $t = getdate(); $dt = pack('vv', $t['hours'] << 11 | $t['minutes'] << 5 | $t['seconds'] >> 1, ($t['year'] - 1980) << 9 | $t['mon'] << 5 | $t['mday']); $n = strlen($data); $h = pack('vvv', 20, 0x0800, 0) . $dt . pack('VVV', crc32($data), $n, $n) . pack('vv', strlen($name), 0); $at = ftell($z['f']);
    fwrite($z['f'], "PK\x03\x04" . $h . $name); fwrite($z['f'], $data); $z['c'] .= "PK\x01\x02" . pack('v', 20) . $h . pack('vvvVV', 0, 0, 0, 0, $at) . $name; $z['n']++;
}
/** 依頼主に渡す写真一式。写真と一覧の CSV。「社内だけ」にした写真は入れず、その枚数と理由の欄を一覧に書く。戻り値はファイルの場所。 */
function ky_photo_zip(int $site, string $from, string $to): string
{
    $f = (string)tempnam(sys_get_temp_dir(), 'kyz'); $z = array('f' => fopen($f, 'wb'), 'c' => '', 'n' => 0); $h = fopen('php://temp', 'r+'); fwrite($h, "\xEF\xBB\xBF"); ky_put($h, array('ファイル', '建物', '面', '撮った日', '何の写真か', '説明', '隠した所')); $held = 0;
    foreach (ky_faces($site) as $t) foreach (ky_photos($t, $from, $to) as $x) { $p = ky_dir() . '/files/' . basename($x['path']); if (!(int)$x['pub']) { $held++; continue; } if (!is_file($p)) continue; $n = '写真/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $t['no']) . '_' . $x['day'] . '_' . $x['id'] . '.jpg'; ky_zip_add($z, $n, (string)file_get_contents($p)); ky_put($h, array($n, $t['sname'], ky_fname($t), $x['day'], $x['what'], $x['caption'], (int)$x['masked'] ? 'あり（近所・人の写り込みを隠した）' : '')); }
    if ($held) ky_put($h, array('入れていない写真 ' . $held . ' 枚', '', '', '', '', '近所の家や人が写っているなどの理由で、渡していない写真の数')); rewind($h); ky_zip_add($z, '写真の一覧.csv', (string)stream_get_contents($h)); fclose($h); $at = ftell($z['f']); fwrite($z['f'], $z['c'] . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $z['n'], $z['n'], strlen($z['c']), $at, 0)); fclose($z['f']); return $f;
}

/* ================= ログイン（1人ずつ） ================= */
function ky_new_stamp(): string { return bin2hex(random_bytes(12)); }
/** 入った印。置いたフォルダ・人・役割・合言葉のハッシュ・stamp から作り、開くたびに確かめる（同じホストに複数置いても混ざらない・停止や変更ですぐ止まる）。 */
function ky_fp(array $u): string { return hash('sha256', implode("\0", array(KY_HOME, realpath(KY_DATA_DIR) ?: KY_DATA_DIR, $u['id'], $u['role'], $u['hash'], $u['stamp']))); }
function ky_session_start(): void
{
    session_name('kyane_' . substr(hash('sha256', KY_HOME . "\0" . KY_DATA_DIR), 0, 12));
    ini_set('session.use_strict_mode', '1'); ini_set('session.use_only_cookies', '1');
    session_set_cookie_params(array('lifetime' => 0, 'path' => ky_path(), 'secure' => ky_https(), 'httponly' => true, 'samesite' => 'Lax'));
    session_start();
}
/** いま入っている人。毎回データベースを読み、停止・合言葉の変更・役割の変更があれば、入っていないものとする。 */
function ky_me(): ?array
{
    static $me = false; if ($me !== false) return $me;
    if (KY_DEMO) { $r = ($_SESSION['ky_demo_role'] ?? '') === 'field' ? 'field' : 'office'; return $me = array('id' => $r === 'field' ? 2 : 1, 'name' => $r === 'field' ? '見本 二郎' : '見本 一子', 'login' => 'demo', 'role' => $r); }
    $s = $_SESSION['ky_in'] ?? null; if (!is_array($s)) return $me = null; $u = ky_get('users', (int)($s['id'] ?? 0));
    return $me = $u && (int)$u['active'] === 1 && hash_equals(ky_fp($u), (string)($s['fp'] ?? '')) ? $u : null;
}
function ky_in(): bool { return ky_me() !== null; }
function ky_office(): bool { return (ky_me()['role'] ?? '') === 'office'; }
function ky_enter(array $u): void { session_regenerate_id(true); $_SESSION = array('ky_in' => array('id' => (int)$u['id'], 'fp' => ky_fp($u))); }
function ky_roles(): array { return array('office' => '事務', 'field' => '現場担当'); }
/** 合言葉の決まり。戻り値はエラーの言葉。 */
function ky_pass_check(string $p, string $login): string
{
    if (mb_strlen($p) < KY_PASS_MIN) return '合言葉は ' . KY_PASS_MIN . ' 文字以上にしてください。'; if (strlen($p) > 72) return '合言葉が長すぎます（72バイトまで）。';
    return $login !== '' && mb_stripos($p, $login) !== false ? '合言葉に、入るときの名前を入れないでください。' : (count(array_unique(mb_str_split($p))) < 4 ? '同じ文字の繰り返しの合言葉は使えません。' : '');
}
/** ほかに、入れる事務の人がいるか（最後の1人を停止・変更させない）。 */
function ky_other_office(int $id): bool { return ky_count("SELECT COUNT(*) FROM users WHERE role = 'office' AND active = 1 AND id <> ?", array($id)) > 0; }
function ky_csrf(): string { if (empty($_SESSION['ky_csrf'])) $_SESSION['ky_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['ky_csrf']) . '">'; }
function ky_csrf_ok(): bool { return isset($_SESSION['ky_csrf'], $_POST['csrf']) && is_string($_POST['csrf']) && hash_equals((string)$_SESSION['ky_csrf'], $_POST['csrf']); }
function ky_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function ky_go(string $url): void { header('Location: ' . $url); }
/**
 * 合言葉を試す回数（10分で、同じ接続元から10回・同じ名前へ20回まちがえるまで）。確かめる前に1回と数え、合っていたら外す。
 * ファイルに鍵を掛けて読み書きするので、同時に何本送られても数え落とさない。false なら止めている。
 */
function ky_gate(string $file, string $login = '', bool $undo = false): bool
{
    $h = @fopen(ky_dir() . '/' . $file, 'c+'); if (!$h) return false;
    flock($h, LOCK_EX); $now = time(); $keys = array('ip:' . (string)($_SERVER['REMOTE_ADDR'] ?? '') => 10); if ($login !== '') $keys['login:' . hash('sha256', mb_strtolower($login))] = 20;
    $a = json_decode((string)stream_get_contents($h), true) ?: array();
    foreach ($a as $k => $ts) { $a[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$a[$k]) unset($a[$k]); }
    $ok = true; foreach ($keys as $k => $max) if (count($a[$k] ?? array()) >= $max) $ok = false;
    if ($undo) { foreach ($keys as $k => $_) if (!empty($a[$k])) { array_pop($a[$k]); if (!$a[$k]) unset($a[$k]); } } elseif ($ok) foreach ($keys as $k => $_) $a[$k][] = $now;
    ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($a)); fflush($h); flock($h, LOCK_UN); fclose($h);
    return $ok;
}

/* ================= 画面の共通部品 ================= */
function ky_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    $robots = !KY_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KY_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#6e3318;--ink:#1b2329;--mut:#55626c;--line:#eadcd2;--paper:#fcf9f6;--soft:#f6e9e0}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #ccd7de}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px;white-space:nowrap}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.leak,.lv.trouble,.lv.notfixed,.lv.ng{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.draft,.lv.unknown,.lv.hold{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.fixed{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f7ece4;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#fbf1ea;border:1px solid #e2c3b0;color:#6e3318;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . '.photos{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}.photos figure{margin:0;background:#faf6f3;border:1px solid var(--line);border-radius:10px;padding:6px}.photos img{width:100%;height:130px;object-fit:cover;border-radius:6px;display:block}.photos figcaption{font-size:12.5px;color:var(--mut);margin-top:4px;word-break:break-all}.photos .pdf{display:flex;align-items:center;justify-content:center;height:130px;background:#fff;border:1px dashed var(--line);border-radius:6px;font-weight:900;color:var(--bd);text-decoration:none}'
       . 'details.box{background:#fcf8f5;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '.nw{white-space:nowrap}.lnk{border:0;background:none;color:var(--mut);text-decoration:underline;font:inherit;cursor:pointer;padding:0}h3.g{color:var(--bd)}.map{position:relative;min-width:640px;border:1px solid var(--line);border-radius:10px;background:#fff}.map img,.map .blank{display:block;width:100%}.map .blank{aspect-ratio:3/2;background:linear-gradient(var(--line) 1px,transparent 1px) 0 0/100% 10%,linear-gradient(90deg,var(--line) 1px,transparent 1px) 0 0/6.666% 100%}.pin{position:absolute;transform:translate(-50%,-50%);min-width:26px;text-align:center;white-space:nowrap;font-size:12.5px;font-weight:900;line-height:1.3;padding:3px 7px;border-radius:99px;border:2px solid #7b8790;background:#fff;color:var(--ink);text-decoration:none}.pin.s-ok{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.pin.s-near{border-color:#c79a2a;background:#fff4d6;color:#7a5200}.pin.s-ng,.pin.s-over{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.pin.s-unknown{background:#eef0f2;color:#4b5563}.pin.s-fixed{border-style:dashed;border-color:#2f8a4a;color:#1c5e2c}.pin.new{border-color:var(--bd);background:var(--bd);color:#fff;pointer-events:none}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:680px}.scroll-x>table.stack{min-width:0}.stack,.stack tbody,.stack tr,.stack td{display:block}.stack tr:first-child{display:none}.stack tr{border-bottom:1px solid var(--line);padding:8px 0}.stack td{border:0;padding:3px 0}}'
       . '@media print{header.top,.noprint,footer,.demo,.owner-bar{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function ky_top(string $on = ''): void
{
    $tabs = ky_office() ? array('' => 'ホーム', 'sites' => '建物と面', 'clients' => '依頼主', 'due' => '期限', 'insps' => '点検の記録', 'flights' => '飛行の記録', 'works' => '直しと確かめ', 'report' => '報告書') : array('' => 'きょうの点検', 'sites' => '建物と面', 'insps' => '点検の記録', 'flights' => '飛行の記録', 'works' => '直しと確かめ'); $me = $on !== 'login' ? ky_me() : null;
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(ky_u()) . '"><img src="kyane-mascot.png" width="32" height="36" alt="Kurage"><span>' . KY_NAME . '<small>' . h(KY_ORG_NAME) . ($me ? '・' . h($me['name'] . '（' . ky_roles()[$me['role']] . '）') : '') . '</small></span></a>';
    if ($me) { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(ky_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KY_DEMO) echo '<div class="demo bar" style="justify-content:space-between"><span>これはデモです。入っているのは架空の会社と建物の見本（写真は絵）で、あなた専用です（ほかの人には見えません）。2日たつと消えます。</span><form method="post" action="' . h(ky_u('role')) . '">' . ky_csrf() . '<button class="btn gray sm" name="role" value="' . (ky_office() ? 'field' : 'office') . '">' . (ky_office() ? '現場担当の画面にする' : '事務の画面に戻す') . '</button></form></div>';
}
/** 画面と印刷の下に必ず出す断り。 */
function ky_disclaimer(): string { return 'この台帳は、地上・高所カメラ・ドローンなどで見えた範囲の点検の記録です。建物が安全なこと・雨漏りしないことの証明ではなく、直す工事が要るかどうかを決めるものでもありません。建築基準法 第12条の定期報告の調査や、建築士などの調査の代わりにもなりません。「未確認」「見られない」は、傷みが無いという意味ではありません。'; }
function ky_foot(): void
{
    $me = http_response_code() === 200 || ky_in() ? ky_me() : null;
    echo '<p class="mut noprint" style="margin-top:16px">' . h(ky_disclaimer()) . ($me ? '確かめる先は <a href="' . h(ky_u('rules')) . '">決まりと出どころ</a> に載せています。' : '') . '</p></div><footer>' . KY_NAME;
    if ($me) echo '　<a href="' . h(ky_u('rules')) . '">決まりと出どころ</a>';
    if (ky_office()) echo '　<a href="' . h(ky_u('users')) . '">使う人</a>　<a href="' . h(ky_u('settings')) . '">設定</a>';
    if (!KY_DEMO && $me) echo '　<a href="' . h(ky_u('password')) . '">自分の合言葉</a>　<form method="post" action="' . h(ky_u('logout')) . '" style="display:inline">' . ky_csrf() . '<button class="lnk">ログアウト</button></form>';
    if (KY_DEMO) echo '<p style="margin:6px 0">これはデモです。<a href="./#ref=kyane-demo-foot">製品の説明を見る</a></p>';
    echo '</footer></body></html>';
}
function ky_404(string $why = '見つかりません', int $code = 404): void { http_response_code($code); ky_head($why . '｜' . KY_NAME); ky_top('x'); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(ky_u()) . '">はじめの画面へ</a></div>'; ky_foot(); }
function ky_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . nl2br(h($err)) . '</div>' : ''); }
function ky_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function ky_flash(?string $s = null): string { if ($s !== null) { $_SESSION['ky_flash'] = $s; return ''; } $m = (string)($_SESSION['ky_flash'] ?? ''); unset($_SESSION['ky_flash']); return $m; }
/** 期限の文字（画面と印刷の両方で使う）。分からないものは「未確認」。 */
function ky_due_text(array $d): string
{
    if ($d['st'] === 'unknown') return '未確認'; if ($d['st'] === 'na') return $d['why'];
    $n = ky_days(ky_today(), $d['date']); return $d['date'] . '（' . ($n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . '）';
}
function ky_due_cell(array $d): string
{
    if ($d['st'] === 'na') return ky_tag('gray', $d['why']); $why = '<br><span class="mut">' . h($d['why']) . '</span>'; if ($d['st'] === 'unknown') return ky_tag('unknown', '未確認') . $why;
    $n = ky_days(ky_today(), $d['date']); return '<b class="nw">' . h($d['date']) . '</b> ' . ky_tag($d['st'], $n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日') . $why;
}
function ky_judge_tag(string $j): string { $x = ky_judges()[$j] ?? null; return $x ? ky_tag($x[1], $x[0]) : ky_tag('unknown', '未確認'); }
function ky_result_tag(array $v, string $fkind): string { $r = ky_result($v, $fkind); return ky_tag($r['st'], $r['text']); }
function ky_level_tag(string $k): string { $x = ky_levels()[$k] ?? null; return $x ? ky_tag($x[1], $x[0]) : ky_tag('unknown', '未確認'); }
function ky_change_tag(string $k): string { $x = ky_changes()[$k] ?? null; return $x ? ky_tag($x[1], $x[0]) : ky_tag('unknown', '未確認'); }
function ky_u_na(string $x): string { return $x !== '' ? h($x) : ky_tag('unknown', '未確認'); }
function ky_multi_boxes(string $name, array $opt, string $json): string { $c = ky_json($json); $o = ''; foreach ($opt as $k => $l) $o .= '<label class="c"><input type="checkbox" name="' . $name . '[]" value="' . h($k) . '"' . (in_array($k, $c, true) ? ' checked' : '') . '> <span>' . h(is_array($l) ? $l[0] : $l) . '</span></label>'; return $o; }
function ky_get_i(string $k): int { return is_scalar($_GET[$k] ?? 0) ? (int)($_GET[$k] ?? 0) : 0; }
function ky_get_s(string $k): string { return is_string($_GET[$k] ?? '') ? ($_GET[$k] ?? '') : ''; }
function ky_post_s(string $k, int $n = 300): string { return is_string($_POST[$k] ?? '') ? mb_substr(trim(mb_scrub($_POST[$k] ?? '', 'UTF-8')), 0, $n) : ''; }
function ky_once(): string { return is_string($_POST['once'] ?? null) && preg_match('/^[a-f0-9]{24}$/', $_POST['once']) ? $_POST['once'] : bin2hex(random_bytes(12)); }
function ky_once_js(): string { return '<script>(function(){var f=document.querySelector("form[data-once]");if(!f)return;f.addEventListener("submit",function(e){if(f.dataset.sent){e.preventDefault();return}f.dataset.sent=1});addEventListener("pageshow",function(){delete f.dataset.sent})})()</script>'; }
function ky_begin(string $title, string $tab, string $btn = '', string $err = ''): void { ky_head($title . '｜' . KY_NAME); ky_top($tab); echo ky_msgs(ky_flash(), $err) . ky_h1($title, $btn); }
function ky_card(string $h, string $body): string { return '<div class="card"><h2>' . h($h) . '</h2>' . $body . '</div>'; }

function ky_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        if (!empty($f['g'])) $o .= '<h3 class="g" data-g="' . h($k) . '">' . h($f['g']) . '</h3>';
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : ''); $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        $o .= '<div class="' . $w . '" data-f="' . h($k) . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select' || $t === 'ref') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] ?? array('' => '（なし）') as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '" placeholder="' . h($f['ph'] ?? ($t === 'date' ? '2026-04-01' : '')) . '"' . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。読めない値は、黙って空にしない。 */
function ky_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text'; $in = $src[$k] ?? ''; $in = is_scalar($in) ? (string)$in : '';
        if ($t === 'check') { $v[$k] = $in !== '' && $in !== '0' ? 1 : 0; continue; }
        $raw = trim(mb_scrub($in, 'UTF-8')); $e = '';
        if (!empty($f['req']) && $raw === '') $e = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        if ($t === 'date' && $raw !== '') { $d = ky_date($raw); if ($d === '') $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、暦に無いか読めない日付です。2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && !empty($f['int']) && $raw !== '') { $x = ky_int($raw); if ($x === null || $x > $f['max']) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、' . $f['max'] . ' までの整数で入れてください。'; else $raw = (string)$x; }
        elseif ($t === 'num' && $raw !== '') { $x = ky_num($raw, (float)$f['max']); if ($x === null) $e = $f['l'] . '「' . mb_substr($raw, 0, 30) . '」は、' . $f['max'] . ' までの数（小数は1けた）で入れてください。'; $raw = $x ?? $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) { $e = $f['l'] . 'の値が選ぶ欄にありません。'; $raw = ''; }
        if ($e !== '' && $err === '') $err = $e;
        $v[$k] = mb_substr((string)$raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
function ky_h1(string $t, string $btn = ''): string { return '<div class="bar" style="justify-content:space-between"><h1>' . h($t) . '</h1><div class="bar noprint">' . $btn . '</div></div>'; }
function ky_a(string $label, string $p, array $q = array(), string $cls = 'btn ghost sm'): string { return '<a class="' . $cls . '" href="' . h(ky_u($p, $q)) . '">' . h($label) . '</a>'; }
/** $stack=true は、スマホで1行ずつ縦に並べる（押す所が画面の外に出ないように）。 */
function ky_table(array $head, array $rows, string $empty, bool $stack = false): string
{
    if (!$rows) return '<p class="mut">' . h($empty) . '</p>';
    $o = '<div class="scroll-x"><table' . ($stack ? ' class="stack"' : '') . '><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; }
    return $o . '</table></div>';
}
/** 登録と直しの共通の形。 */
function ky_edit_form(string $title, array $spec, array $v, string $err, string $del, string $tab, string $lead = ''): void
{
    ky_head($title . '｜' . KY_NAME); ky_top($tab);
    echo '<div class="card"><h1>' . h($title) . '</h1>' . ($lead !== '' ? '<p class="mut">' . h($lead) . '</p>' : '') . ky_msgs('', $err) . '<form method="post">' . ky_csrf() . ky_fields($spec, $v) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>'
       . ($del !== '' ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . ky_csrf() . '<button class="btn gray sm" name="del" value="1">' . h($del) . '</button></form>' : '') . '</div>';
    ky_foot();
}
/* ----- 写真・書類 ----- */
function ky_files(string $owner, int $id, bool $pub = false): array { return ky_all('SELECT * FROM files WHERE owner = ? AND owner_id = ?' . ($pub ? ' AND pub = 1' : '') . ' ORDER BY id', array($owner, $id)); }
/** 写真を読み直して書き出す。スマホの写真に入っている撮影の場所（GPS）などの情報は、ここで落ちる。長い辺は 1600px まで。戻り値はエラーの言葉。 */
function ky_photo_write(string $src, string $mime, string $dst): string
{
    $s = @getimagesize($src); if (!$s || $s[0] < 1 || $s[1] < 1) return '写真を読めませんでした。';
    if ($s[0] * $s[1] > 50000000) return '写真の画素数が大きすぎます（5,000万画素まで）。';
    @ini_set('memory_limit', '512M'); $im = $mime === 'image/png' ? @imagecreatefrompng($src) : @imagecreatefromjpeg($src); if (!$im) return '写真を読めませんでした。';
    $o = 1; if ($mime === 'image/jpeg' && function_exists('exif_read_data')) $o = (int)((@exif_read_data($src) ?: array())['Orientation'] ?? 1);
    $k = min(1, 1600 / max($s[0], $s[1])); $w = max(1, (int)round($s[0] * $k)); $h = max(1, (int)round($s[1] * $k));
    $n = imagecreatetruecolor($w, $h); imagefill($n, 0, 0, imagecolorallocate($n, 255, 255, 255)); imagecopyresampled($n, $im, 0, 0, 0, 0, $w, $h, $s[0], $s[1]); imagedestroy($im);
    $deg = array(3 => 180, 6 => -90, 8 => 90)[$o] ?? 0; if ($deg) { $r = imagerotate($n, $deg, 0); if ($r) $n = $r; }
    return imagejpeg($n, $dst, 82) ? '' : '写真を置けませんでした。';
}
/** 送られた中に写真があるか。 */
function ky_has_upload($files): bool { return is_array($files) && is_array($files['error'] ?? null) && (bool)array_filter($files['error'], fn($e) => $e !== UPLOAD_ERR_NO_FILE); }
/** 近所の家・人・車の番号・表札・窓の中が写っていないかを確かめた印。写真を送るときは必ず要る。 */
function ky_clear_error($files): string { return ky_has_upload($files) && !isset($_POST['clear']) ? '写真を置くには、「近所の家・人・車の番号・表札・窓の中が写っていないか確かめた」に印を付けてください（写っているときは、置いたあとに「隠す」で消せます）。' : ''; }
function ky_photo_inputs(string $ph, bool $pdf = false, bool $pub = true): string
{
    return '<div><input type="file" name="photo[]" multiple accept="image/jpeg,image/png' . ($pdf ? ',application/pdf' : '') . '" data-shrink aria-label="写真"><p class="mut shr" style="margin:4px 0"></p></div><input type="text" name="cap" value="' . h(ky_post_s('cap', 120)) . '" placeholder="' . h($ph) . '" aria-label="写真の説明"><label class="c"><input type="checkbox" name="clear" value="1"> <span>近所の家・人・車の番号・表札・窓の中が写っていないか確かめた（写っている写真は、置いたらすぐ「隠す」で消す）</span></label>'
       . ($pub ? '<label class="c"><input type="checkbox" name="pub" value="1" checked> <span>報告書に載せ、写真一式で渡す</span></label>' : '') . '<p class="mut">写真に入っている撮影の場所（GPS）などの情報は、保存のときに落とします。</p>';
}
/** アップロードされたファイルを置く。写真は JPEG に書き直す。PDF は図面と、報告書・契約の控えなどの書類だけ。戻り値はエラーの言葉（'' なら置けた・送られていない）。 */
function ky_save_file(string $owner, int $id, array $f, string $caption = '', int $pub = 0): string
{
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return 'ファイルを受け取れませんでした（大きすぎる可能性があります）。';
    $max = (KY_DEMO ? 3 : (int)KY_FILE_MAX_MB) * 1024 * 1024; if ($f['size'] > $max) return 'ファイルは ' . ($max / 1048576) . 'MB までです。';
    $w = ky_guard(array('写真の説明' => $caption), false); if ($w !== '') return $w . '写真は置いていません。';
    $pdf = in_array($owner, array('site', 'work'), true); $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 8); $dir = ky_dir() . '/files'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    $mime = str_starts_with($head, "\xFF\xD8\xFF") ? 'image/jpeg' : ($head === "\x89PNG\r\n\x1A\n" ? 'image/png' : ($pdf && str_starts_with($head, '%PDF-') ? 'application/pdf' : ''));
    if ($mime === '') return $pdf ? 'ファイルは PDF・JPEG・PNG を選んでください。' : '写真は JPEG か PNG を選んでください。';
    $name = bin2hex(random_bytes(12)) . ($mime === 'application/pdf' ? '.pdf' : '.jpg');
    if ($mime === 'application/pdf') { if (!copy($f['tmp_name'], $dir . '/' . $name)) return 'ファイルを置けませんでした。'; }
    else { $e = ky_photo_write($f['tmp_name'], $mime, $dir . '/' . $name); if ($e !== '') return $e; $mime = 'image/jpeg'; }
    ky_insert('files', array('owner' => $owner, 'owner_id' => $id, 'name' => mb_substr(basename((string)$f['name']), 0, 120), 'path' => $name, 'mime' => $mime, 'size' => (int)filesize($dir . '/' . $name), 'caption' => mb_substr(trim(mb_scrub($caption, 'UTF-8')), 0, 120), 'pub' => $pub));
    return '';
}
/** 複数のファイル（name="photo[]"）をまとめて置く。 */
function ky_save_files(string $owner, int $id, array $files, string $cap, int $pub): string
{
    if (!isset($files['name']) || !is_array($files['name'])) return ''; $errs = array();
    foreach (array_keys($files['name']) as $i) { $e = ky_save_file($owner, $id, array('name' => $files['name'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]), $cap, $pub); if ($e !== '') $errs[] = $e; }
    return implode(' ', array_unique($errs));
}
/**
 * 写り込みを隠す。四角（左・上・幅・高さ、写真に対する％）の中を、元に戻せない大きな色のます目に塗りかえ、元の写真に上書きする。
 * ます目の1つは四角の短い辺の3分の1（少なくとも24画素）。元の写真はどこにも残さない。戻り値はエラーの言葉。
 */
function ky_mask_photo(int $fid, array $rects): string
{
    $f = ky_get('files', $fid); $p = $f ? ky_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || $f['mime'] !== 'image/jpeg' || !is_file($p)) return '写真が見つかりません。'; $ok = array();
    foreach (array_slice($rects, 0, 30) as $r) if (is_array($r) && count($r) === 4 && count(array_filter($r, 'is_numeric')) === 4) { [$x, $y, $w, $h] = array_map('floatval', array_values($r)); $x2 = min(100, $x + $w); $y2 = min(100, $y + $h); $x = max(0, $x); $y = max(0, $y); if ($x2 - $x >= 0.5 && $y2 - $y >= 0.5) $ok[] = array($x, $y, $x2, $y2); }
    if (!$ok) return '隠す所を、写真の上で四角に囲んでください。'; @ini_set('memory_limit', '512M'); $im = @imagecreatefromjpeg($p); if (!$im) return '写真を読めませんでした。'; $W = imagesx($im); $H = imagesy($im);
    foreach ($ok as [$x, $y, $x2, $y2]) {
        $l = (int)floor($x * $W / 100); $t = (int)floor($y * $H / 100); $w = max(1, min($W - $l, (int)ceil($x2 * $W / 100) - $l)); $h = max(1, min($H - $t, (int)ceil($y2 * $H / 100) - $t)); $b = max(24, intdiv(min($w, $h), 3)); $nw = max(1, intdiv($w, $b)); $nh = max(1, intdiv($h, $b));
        $s = imagecreatetruecolor($nw, $nh); imagecopyresampled($s, $im, 0, 0, $l, $t, $nw, $nh, $w, $h); imagecopyresized($im, $s, $l, $t, 0, 0, $w, $h, $nw, $nh); imagedestroy($s);
    }
    $tmp = $p . '.tmp'; if (!imagejpeg($im, $tmp, 85) || !rename($tmp, $p)) return '写真を置けませんでした。'; clearstatcache(); ky_update('files', $fid, array('masked' => 1, 'size' => (int)filesize($p))); return '';
}
function ky_files_block(string $owner, int $id, bool $edit = true): string
{
    $fs = ky_files($owner, $id); if (!$fs) return '<p class="mut">まだありません。</p>'; $o = '<div class="photos">';
    foreach ($fs as $f) {
        $u = h(ky_u('file', array('id' => $f['id'], 'v' => substr((string)$f['updated_at'], -8)))); $img = $f['mime'] !== 'application/pdf'; $n = h($f['caption'] !== '' ? $f['caption'] : ($img ? '写真 ' . $f['id'] : $f['name'])); $rep = $img && in_array($owner, array('insp', 'obs', 'work'), true);
        $o .= '<figure><a ' . ($img ? '' : 'class="pdf" ') . 'href="' . $u . '" target="_blank" rel="noopener">' . ($img ? '<img src="' . $u . '" alt="' . $n . '" loading="lazy">' : 'PDF') . '</a><figcaption>' . $n . ($rep ? '<br>' . ky_tag((int)$f['pub'] ? 'ok' : 'gray', (int)$f['pub'] ? '渡す' : '社内だけ') : '') . ((int)$f['masked'] ? ' ' . ky_tag('gray', '隠した所あり') : '') . '</figcaption>';
        if ($edit) $o .= '<div class="bar">' . ($img ? ky_a('隠す', 'mask', array('id' => $f['id']), 'btn gray sm') : '') . (ky_office() ? '<form method="post" class="bar" action="' . h(ky_u('file_edit', array('id' => $f['id']))) . '">' . ky_csrf() . ($rep ? '<button class="btn gray sm" name="pub" value="' . ((int)$f['pub'] ? 0 : 1) . '">' . ((int)$f['pub'] ? '社内だけにする' : '渡す') . '</button>' : '') . '<button class="btn gray sm" name="del" value="1" onclick="return confirm(\'このファイルを消します。元に戻せません。\')">消す</button></form>' : '') . '</div>';
        $o .= '</figure>';
    }
    return $o . '</div>';
}
function ky_delete_files(string $owner, int $id): void { foreach (ky_files($owner, $id) as $f) @unlink(ky_dir() . '/files/' . basename((string)$f['path'])); ky_exec('DELETE FROM files WHERE owner = ? AND owner_id = ?', array($owner, $id)); }
/** 送る前に、スマホの中で写真を小さくする（電波の弱い所でも送れるように）。できない端末では、そのまま送る。 */
function ky_shrink_js(): string
{
    return '<script>document.querySelectorAll("input[type=file][data-shrink]").forEach(function(el){el.addEventListener("change",async function(){if(el.dataset.busy||!window.createImageBitmap||!window.DataTransfer)return;var f=el.closest("form"),bs=f.querySelectorAll("button"),n=el.parentNode.querySelector(".shr");el.dataset.busy=1;bs.forEach(function(b){b.disabled=true});n.textContent="写真を準備しています…";try{var dt=new DataTransfer();for(var x of el.files){if(!/^image\/(jpeg|png)$/.test(x.type)){dt.items.add(x);continue}try{var b=await createImageBitmap(x,{imageOrientation:"from-image"}),k=Math.min(1,1600/Math.max(b.width,b.height)),c=document.createElement("canvas");c.width=Math.round(b.width*k);c.height=Math.round(b.height*k);var g=c.getContext("2d");g.fillStyle="#fff";g.fillRect(0,0,c.width,c.height);g.drawImage(b,0,0,c.width,c.height);var y=await new Promise(function(r){c.toBlob(r,"image/jpeg",0.82)});dt.items.add(y?new File([y],x.name.replace(/\.\w+$/,"")+".jpg",{type:"image/jpeg"}):x)}catch(e){dt.items.add(x)}}el.files=dt.files}catch(e){}n.textContent=el.files.length+" 枚";bs.forEach(function(b){b.disabled=false});delete el.dataset.busy})})</script>';
}
