<?php
/**
 * Kurage 屋根外壁点検台帳（kyane）
 *
 * ドローンや高所カメラで建物を点検する会社が、建物の面（屋根・外壁の東西南北など）ごとの台帳を作り、点検の記録と写真、傷みの場所の見比べ、
 * 直しと確かめの経過、飛行の記録、依頼主へ出す報告書の印刷と写真一式の受け渡しを受け持つ。
 * 記録は、見えた範囲をそのまま残す。危険か安全か・工事が要るかは決めない。工事をせかす言葉と、保険の請求を勧める言葉は保存しない。
 *
 *   ?p=            ホーム                ?p=clients 依頼主    ?p=client&id=      ?p=sites 建物      ?p=site&id= 建物（図と面の一覧）
 *   ?p=walk&site=  順に点検する          ?p=face&id= 面の台帳 ?p=insp_edit&face=／&id= 点検を入れる  ?p=marks&id= その回の傷みの場所  ?p=mark&id= 写真の見比べ
 *   ?p=works       直しと確かめ          ?p=flights 飛行の記録  ?p=due 期限の一覧  ?p=report&site= 報告書  ?p=zip 写真一式  ?p=mask&id= 写り込みを隠す  ?p=rules 決まりと出どころ
 *
 * 入る人は1人ずつ登録する（事務・現場担当）。停止した人・合言葉を変えた人の開いたままの画面は、次の操作で止まる。
 *
 * 置くもの: kyane.php / kyane_core.php / kyane_seido.php / kyane_print.php / kyane-mascot.png / kyane_config.php
 * データ : kyane_data/（SQLite と写真・PDF。初回に .htaccess で外から読めないようにする。写真は、入った人だけが ?p=file で開ける）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
require __DIR__ . '/kyane_core.php';
/* ================= 入口 ================= */
/** 現場担当が開ける画面。ここに無い画面（依頼主・報告書・写真一式・CSV・使う人・設定など）は、サーバー側で断る。 */
function ky_field_pages(): array { return array('', 'sites', 'site', 'walk', 'face', 'insps', 'insp_edit', 'marks', 'mark', 'works', 'work_done', 'flights', 'flight_edit', 'file', 'mask', 'print', 'rules', 'role', 'password', 'logout'); }
if (PHP_SAPI !== 'cli' || getenv('KY_WEB_TEST')) {
    if (($_GET['api'] ?? '') === 'mcp') { ky_api_mcp(); exit; }
    ky_session_start();
    $p = ky_get_s('p'); $id = ky_get_i('id');
    if ($p === 'login' || !ky_in()) { ky_page_login(); exit; }
    if (ky_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { ky_404('送った写真が大きすぎて、受け取れませんでした。枚数を減らして、もう一度送ってください（記録は保存されていません）', 413); exit; }
    if (ky_post() && !ky_csrf_ok()) { ky_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); exit; }
    $pages = array('' => 'home') + array_combine($x = array('clients', 'client', 'client_edit', 'sites', 'site', 'site_edit', 'map', 'walk', 'face', 'face_edit', 'insps', 'insp_edit', 'marks', 'mark', 'works', 'work_edit', 'work_done', 'due', 'flights', 'flight_edit', 'report', 'zip', 'users', 'user_edit', 'password', 'import', 'csv', 'print', 'file', 'file_edit', 'file_add', 'mask', 'settings', 'rules', 'role', 'logout'), $x);
    if (!isset($pages[$p]) || ($p === 'role' && !KY_DEMO) || (KY_DEMO && in_array($p, array('user_edit', 'password', 'logout'), true))) ky_404();
    elseif (!ky_office() && !in_array($p, ky_field_pages(), true)) ky_404('この画面は、事務の人だけが開けます', 403);
    else { if (in_array($p, array('file', 'zip', 'csv'), true)) { ky_me(); session_write_close(); } ('ky_page_' . $pages[$p])($id); }   // 写真を並べて開いても、1枚ずつの順番待ちにしない
    exit;
}

function ky_page_role(): void { if (ky_post()) $_SESSION['ky_demo_role'] = ($_POST['role'] ?? '') === 'field' ? 'field' : 'office'; ky_go(ky_u()); }
function ky_page_logout(): void { if (ky_post()) { $_SESSION = array(); session_regenerate_id(true); } ky_go(ky_u()); }
/** ログイン。使う人がまだ1人もいないときだけ、設定の合言葉で最初の事務の人を登録する。 */
function ky_page_login(): void
{
    if (KY_DEMO) { ky_go(ky_u()); return; }
    $err = ''; $first = ky_count('SELECT COUNT(*) FROM users') === 0; $login = ky_post_s('login', 40); $name = ky_post_s('name', 60); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
    if (ky_post() && !isset($_POST['enter'])) { http_response_code(401); $err = '入り直しが必要です。送った内容は保存されていません（使う人の停止・合言葉の変更・時間切れのときに出ます）。'; }
    elseif (ky_post()) {
        if (!ky_gate('login_fail.json', $first ? '' : $login)) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってから入ってください。'; }
        elseif ($first) {
            if (KY_SETUP_PASS === '') $err = '最初の登録の合言葉（KY_SETUP_PASS）が設定されていません。kyane_config.php に書いてください。';
            elseif (!hash_equals((string)KY_SETUP_PASS, is_string($_POST['setup'] ?? null) ? $_POST['setup'] : '')) { $err = '最初の登録の合言葉が違います。'; usleep(400000); }
            elseif (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $login) || $name === '') $err = '入るときの名前（半角の英数字 2文字以上）と、表示する名前を入れてください。';
            elseif (($e = ky_pass_check($pass, $login)) !== '') $err = $e;
            else { ky_exec("INSERT INTO users (login, name, role, hash, stamp, created_at, updated_at) SELECT ?, ?, 'office', ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM users)", array($login, $name, password_hash($pass, PASSWORD_DEFAULT), ky_new_stamp(), ky_now(), ky_now())); $u = ky_one('SELECT * FROM users WHERE login = ?', array($login)); if ($u && password_verify($pass, $u['hash'])) { ky_gate('login_fail.json', '', true); ky_enter($u); ky_flash('最初の人を登録しました。KY_SETUP_PASS は、もう使いません。設定ファイルから消してかまいません。'); ky_go(ky_u()); return; } $err = 'もう登録されています。入り直してください。'; }
        } else {
            $u = ky_one('SELECT * FROM users WHERE login = ? COLLATE NOCASE', array($login)); $ok = password_verify($pass, $u['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuW5p4y0G5C1xqGq9N0S7b0m2QkL5xj6K') && $u;   // 名前が無いときも同じだけ計算する
            if ($ok && (int)$u['active'] === 1) { ky_gate('login_fail.json', $login, true); if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) { $u['hash'] = password_hash($pass, PASSWORD_DEFAULT); ky_exec('UPDATE users SET hash = ? WHERE id = ?', array($u['hash'], (int)$u['id'])); } ky_exec('UPDATE users SET last_at = ? WHERE id = ?', array(ky_now(), (int)$u['id'])); ky_enter($u); ky_go(ky_u()); return; }
            $err = '名前か合言葉が違うか、いまは使えない人です。'; usleep(400000);
        }
    }
    ky_head(($first ? '最初の登録' : 'ログイン') . '｜' . KY_NAME); ky_top('login');
    echo '<div class="card" style="max-width:460px;margin:30px auto"><h1>' . ($first ? '最初の人を登録する' : 'ログイン') . '</h1>' . ky_msgs('', $err) . '<form method="post" action="' . h(ky_u('login')) . '">' . ($first ? '<p class="mut">まだ誰も登録されていません。設定ファイルの KY_SETUP_PASS を入れて、事務の人を1人登録します。</p><label class="f" for="setup">最初の登録の合言葉（KY_SETUP_PASS）</label><input type="password" id="setup" name="setup" autocomplete="off"><label class="f" for="name">表示する名前</label><input type="text" id="name" name="name" value="' . h($name) . '">' : '')
       . '<label class="f" for="login">入るときの名前</label><input type="text" id="login" name="login" value="' . h($login) . '" autocomplete="username" autocapitalize="none"><label class="f" for="pass">合言葉' . ($first ? '（' . KY_PASS_MIN . '文字以上）' : '') . '</label><input type="password" id="pass" name="pass" autocomplete="' . ($first ? 'new' : 'current') . '-password"><p style="margin-top:12px"><button class="btn" name="enter" value="1">' . ($first ? '登録して入る' : '入る') . '</button></p></form></div>'; ky_foot();
}

/* ----- 使う人 ----- */
function ky_page_users(): void
{
    ky_begin('使う人', 'x', KY_DEMO ? '' : ky_a('人を足す', 'user_edit', array(), 'btn sm'));
    echo '<div class="card">' . ky_table(array('名前', '入るときの名前', '役割', 'いま', '最後に入った時', ''), array_map(fn($u) => array('<b>' . h($u['name']) . '</b>', h($u['login']), h(ky_roles()[$u['role']]), (int)$u['active'] ? ky_tag('ok', '使える') : ky_tag('gray', '停止'), h(substr($u['last_at'], 0, 16)) ?: '—', KY_DEMO ? '' : ky_a('直す・停止する', 'user_edit', array('id' => $u['id']))), ky_all('SELECT * FROM users ORDER BY active DESC, role DESC, id')), 'まだいません。', true)
       . '<p class="mut">停止した人、合言葉や役割を変えた人は、開いたままの画面でも次の操作から入り直しになります。点検の記録には、入った人の名前が残ります。</p><p class="mut">事務は全部の画面、現場担当は、建物と面を見ること・点検と傷みの場所を入れること・飛行の記録を入れること・決まった確かめを済みにすることができます。</p></div>'; ky_foot();
}
function ky_page_user_edit(int $id): void
{
    $u = $id ? ky_get('users', $id) : array('login' => '', 'name' => '', 'role' => 'field', 'active' => 1); if (!$u) { ky_404('人が見つかりません'); return; } $err = '';
    if (ky_post()) {
        $n = array('login' => ky_post_s('login', 40), 'name' => ky_post_s('name', 60), 'role' => ky_post_s('role') === 'office' ? 'office' : 'field', 'active' => isset($_POST['active']) ? 1 : 0); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
        if (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $n['login'])) $err = '入るときの名前は、半角の英数字と . _ @ - で、2〜40文字にしてください。'; elseif ($n['name'] === '') $err = '表示する名前を入れてください。';
        elseif (ky_one('SELECT id FROM users WHERE login = ? COLLATE NOCASE AND id <> ?', array($n['login'], $id))) $err = '同じ「入るときの名前」の人がいます。';
        elseif (!$id && $pass === '') $err = '最初の合言葉を入れてください。'; elseif ($pass !== '' && ($e = ky_pass_check($pass, $n['login'])) !== '') $err = $e;
        elseif ($id && $u['role'] === 'office' && (int)$u['active'] && ($n['role'] !== 'office' || !$n['active']) && !ky_other_office($id)) $err = '入れる事務の人が、ほかにいません。先に別の事務の人を足してください。';
        if ($err === '') {
            if ($pass !== '') $n['hash'] = password_hash($pass, PASSWORD_DEFAULT); if (!$id || $pass !== '' || $n['role'] !== $u['role'] || $n['active'] !== (int)$u['active']) $n['stamp'] = ky_new_stamp();
            if ($id) ky_update('users', $id, $n); else $id = ky_insert('users', $n); if ($id === (int)ky_me()['id'] && isset($n['stamp']) && $n['active']) $_SESSION['ky_in']['fp'] = ky_fp(ky_get('users', $id));
            ky_flash('保存しました。' . (isset($n['stamp']) ? '前の画面が開いたままでも、入り直しになります。' : '')); ky_go(ky_u('users')); return;
        }
        $u = $n + $u;
    }
    ky_begin($id ? '使う人を直す' : '使う人を足す', 'x', '', $err);
    echo '<div class="card"><form method="post">' . ky_csrf() . '<div class="fg"><div class="w2"><label class="f" for="name">表示する名前（点検の記録と報告に出ます）</label><input type="text" id="name" name="name" value="' . h($u['name']) . '"></div><div class="w2"><label class="f" for="login">入るときの名前（半角の英数字）</label><input type="text" id="login" name="login" value="' . h($u['login']) . '" autocomplete="off" autocapitalize="none"></div><div class="w2"><label class="f" for="role">役割</label><select id="role" name="role">';
    foreach (ky_roles() as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select></div><div class="w2"><label class="f" for="pass">' . ($id ? '新しい合言葉（変えるときだけ）' : '最初の合言葉') . '</label><input type="password" id="pass" name="pass" autocomplete="new-password"><p class="mut" style="margin:2px 0 0">' . KY_PASS_MIN . '文字以上。本人は、あとから「自分の合言葉」で変えられます</p></div><div class="w1"><label class="c"><input type="checkbox" name="active" value="1"' . ((int)$u['active'] ? ' checked' : '') . '> <span>使える（印を外すと停止。開いたままの画面も止まります）</span></label></div></div><p style="margin-top:14px"><button class="btn">保存する</button></p></form><p class="mut">点検の記録に名前が残るので、人は消せません。辞めた人は停止にします。</p></div>'; ky_foot();
}
function ky_page_password(): void
{
    $err = ''; $u = ky_me(); $g = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    if (ky_post()) {
        if (!ky_gate('login_fail.json', $u['login'])) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってからやり直してください。'; }
        elseif (!password_verify($g('old'), $u['hash'])) { $err = 'いまの合言葉が違います。'; usleep(400000); }
        else { ky_gate('login_fail.json', $u['login'], true); if ($g('new') !== $g('new2')) $err = '新しい合言葉の2つの欄が違います。'; else $err = ky_pass_check($g('new'), $u['login']); if ($err === '') { ky_update('users', (int)$u['id'], array('hash' => password_hash($g('new'), PASSWORD_DEFAULT), 'stamp' => ky_new_stamp())); ky_enter(ky_get('users', (int)$u['id'])); ky_flash('合言葉を変えました。ほかの端末で開いている画面は、入り直しになります。'); ky_go(ky_u()); return; } }
    }
    ky_begin('自分の合言葉を変える', 'x', '', $err); echo '<div class="card" style="max-width:460px"><form method="post">' . ky_csrf(); foreach (array('old' => 'いまの合言葉', 'new' => '新しい合言葉（' . KY_PASS_MIN . '文字以上）', 'new2' => '新しい合言葉（もう一度）') as $k => $l) echo '<label class="f" for="' . $k . '">' . $l . '</label><input type="password" id="' . $k . '" name="' . $k . '" autocomplete="' . ($k === 'old' ? 'current' : 'new') . '-password">'; echo '<p style="margin-top:12px"><button class="btn">変える</button></p></form></div>'; ky_foot();
}


/* ----- ホーム ----- */
function ky_flink(array $t, string $id = 'id'): string { return '<a href="' . h(ky_u('face', array('id' => $t[$id]))) . '"><b>' . h(isset($t['fkind']) ? ky_wfname($t) : ky_fname($t)) . '</b></a>'; }
function ky_site_stat(int $site): array { $o = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach (ky_faces($site, true) as $t) { $o['n']++; $o[ky_due($t)['st']]++; } return $o; }
function ky_stat_tags(array $s): string { return trim(($s['over'] ? ky_tag('over', '過ぎた ' . $s['over']) . ' ' : '') . ($s['near'] ? ky_tag('near', '近い ' . $s['near']) . ' ' : '') . ($s['unknown'] ? ky_tag('unknown', '未確認 ' . $s['unknown']) : '')) ?: ($s['n'] ? ky_tag('ok', 'まだ先') : '—'); }
function ky_site_rows(string $w = "s.state = 'use'"): array { return ky_all("SELECT s.*, c.name cname, c.kind ckind, c.origin FROM sites s JOIN clients c ON c.id = s.client_id WHERE $w ORDER BY c.kana, c.name, s.name"); }
function ky_page_home(): void
{
    $of = ky_office(); $ss = ky_site_rows(); $sum = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); $st = array(); foreach ($ss as $s) { $st[$s['id']] = $x = ky_site_stat((int)$s['id']); foreach ($x as $k => $v) $sum[$k] += $v; } $w = ky_works(); $hot = array_values(array_filter($w, fn($x) => in_array($x['kind'], array('oukyu', 'expert'), true))); $ask = count(array_filter($w, fn($x) => $x['state'] === 'asked')); $go = array_values(array_filter($w, fn($x) => $x['state'] === 'ok')); $t = ky_today();
    ky_begin($of ? 'ホーム' : 'きょうの点検　' . $t, '', $of ? ky_a('建物と面を CSV で入れる', 'import') : '');
    $b = fn(string $p, int $n, string $l, bool $ng) => ($of || $p !== 'due' ? '<a class="stat" href="' . h(ky_u($p)) . '">' : '<span class="stat">') . '<b' . ($ng && $n ? ' class="ng"' : '') . '>' . $n . '</b><span>' . h($l) . '</span>' . ($of || $p !== 'due' ? '</a>' : '</span>');
    echo '<div class="grid4">' . $b('due', $sum['over'], '点検の期限を過ぎた面', true) . $b('due', $sum['near'], '期限が近い面', false) . $b('works', count($hot), '早く知らせる・建築士などに見てもらう（まだ）', true) . ($of ? $b('works', $ask, '依頼主の返事待ち', false) : $b('works', count($go), 'することが決まったもの', false)) . '</div>';
    if (!$ss) echo '<div class="info">はじめに、' . ($of ? '依頼主 → 建物 → 面（屋根・外壁の東西南北など）の順に入れます。多いときは CSV でまとめて入れられます。' : '事務の人に、建物と面を入れてもらってください。') . '</div>';
    if ($hot) echo ky_card('早く知らせる・建築士などに見てもらう（まだ終わっていない）', ky_work_table($hot, true));
    $fl = array_values(array_filter(ky_flights(), fn($f) => $f['state'] === 'plan' || ($f['state'] === 'done' && ky_flight_gaps($f)))); if ($fl) echo ky_card('飛ばす予定と、記録がそろっていない飛行', ky_flight_table(array_slice($fl, 0, 10), true));
    echo ky_card('建物ごとの点検', ky_table(array('建物', '面', '期限', ''), array_map(fn($s) => array('<a href="' . h(ky_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['cname']) . '</span>', $st[$s['id']]['n'] . ' 面', ky_stat_tags($st[$s['id']]), ky_a('順に点検する', 'walk', array('site' => $s['id']), 'btn sm')), $ss), '点検中の建物はまだありません。', true));
    if (!$of) { echo ky_card('することが決まったもの', ky_work_table($go, true)); ky_foot(); return; }
    $dr = ky_all("SELECT i.id, i.done_on, i.draft_by, t.no, t.kind, t.dir FROM insps i JOIN faces t ON t.id = i.face_id WHERE i.status = 'draft' ORDER BY i.id DESC"); $rd = ky_all("SELECT r.*, s.name sname FROM reports r JOIN sites s ON s.id = r.site_id WHERE r.draft <> '' ORDER BY r.id DESC");
    if ($dr || $rd) { $l = ''; foreach ($dr as $r) $l .= '<li><a href="' . h(ky_u('insp_edit', array('id' => $r['id']))) . '">' . h($r['done_on'] . ' 点検の記録：' . ky_fname($r)) . '</a> <span class="mut">' . h($r['draft_by']) . '</span></li>'; foreach ($rd as $r) $l .= '<li><a href="' . h(ky_u('report', array('site' => $r['site_id'], 'from' => $r['d_from'], 'to' => $r['d_to']))) . '">' . h('報告書のまとめ：' . $r['sname'] . '（' . $r['d_from'] . '〜' . $r['d_to'] . '）') . '</a> <span class="mut">' . h($r['draft_by']) . '</span></li>'; echo ky_card('AI の下書き（まだ記録になっていません）', '<ul>' . $l . '</ul>'); }
    $al = array();
    foreach ($w as $x) { $n = $x['sname'] . ' ' . ky_wfname($x) . ' ' . ky_work_kinds()[$x['kind']][0]; if ($x['state'] === 'plan') $al[] = array('依頼主にまだ伝えていません：' . $n, 'work_edit', array('id' => $x['id'])); elseif ($x['state'] === 'asked' && ($d = ky_days($x['told_on'], $t)) >= ky_soon('reply')) $al[] = array('返事を ' . $d . '日 待っています：' . $n, 'work_edit', array('id' => $x['id'])); elseif ($x['state'] === 'ok' && $x['plan_on'] !== '' && $x['plan_on'] < $t) $al[] = array('予定の日（' . $x['plan_on'] . '）を過ぎています：' . $n, 'work_edit', array('id' => $x['id'])); }
    foreach (ky_all("SELECT w.*, t.no, t.kind fkind, t.dir, s.name sname FROM works w JOIN faces t ON t.id = w.face_id JOIN sites s ON s.id = t.site_id WHERE w.state = 'done' AND w.after_on <> '' AND w.after_on <= ? AND NOT EXISTS (SELECT 1 FROM insps i WHERE i.face_id = w.face_id AND i.status = '' AND i.done_on >= w.after_on)", array(ky_add_days($t, ky_soon('insp')))) as $x) $al[] = array('直したあとを見る日（' . $x['after_on'] . '）：' . $x['sname'] . ' ' . ky_wfname($x), 'face', array('id' => $x['face_id']));
    foreach (ky_all("SELECT permit_no, MAX(permit_to) d, MAX(id) id FROM flights WHERE permit = 'has' AND permit_no <> '' AND permit_to <> '' GROUP BY permit_no") as $x) { $d = ky_days($t, $x['d']); if ($d >= 0 && $d <= ky_soon('permit')) $al[] = array('飛行の許可・承認 ' . $x['permit_no'] . ' の終わり ' . $x['d'] . '（あと' . $d . '日）', 'flight_edit', array('id' => $x['id'])); }
    foreach (ky_all("SELECT c.* FROM clients c WHERE c.contract_to <> '' AND EXISTS (SELECT 1 FROM sites s WHERE s.client_id = c.id AND s.state = 'use')") as $c) { $x = ky_days($t, $c['contract_to']); if ($x <= ky_soon('contract')) $al[] = array('契約の終わり ' . $c['contract_to'] . ($x < 0 ? '（過ぎています）' : '（あと' . $x . '日）') . '：' . $c['name'], 'client', array('id' => $c['id'])); }
    if ($al) { $l = ''; foreach (array_slice($al, 0, 15) as $x) $l .= '<li><a href="' . h(ky_u($x[1], $x[2])) . '">' . h($x[0]) . '</a></li>'; echo ky_card('確かめること', '<ul>' . $l . '</ul>' . (count($al) > 15 ? '<p class="mut">ほか ' . (count($al) - 15) . ' 件</p>' : '')); } ky_foot();
}

/* ----- 依頼主 ----- */
/** こちらから訪ねた依頼主に出す、訪問販売の決まりの知らせ。 */
function ky_visit_note(array $c): string { return ($c['origin'] ?? '') === 'visit' ? '<div class="note"><b>こちらから訪ねた・電話した依頼主です。</b> 家を訪ねて契約するときは、先に会社の名前と契約を勧める目的を伝える、断った人に続けて勧めない、契約の書面を渡す、受け取った日から8日の間は解除ができる、などの決まりがあります（特定商取引法 第3条〜第9条）。点検の結果を使って、その場で工事の契約を勧めないでください。</div>' : ''; }
function ky_page_clients(): void
{
    ky_begin('依頼主', 'clients', ky_a('依頼主を足す', 'client_edit', array(), 'btn sm'));
    echo '<div class="card">' . ky_table(array('依頼主', '建物', '期限', '契約の終わり'), array_map(function ($c) { $ss = ky_all('SELECT * FROM sites WHERE client_id = ? ORDER BY name', array((int)$c['id'])); $x = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach ($ss as $s) foreach (ky_site_stat((int)$s['id']) as $k => $n) $x[$k] += $n; return array('<a href="' . h(ky_u('client', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h(ky_client_kinds()[$c['kind']] ?? '') . '</span>', h(implode('・', array_column($ss, 'name'))) . '（' . $x['n'] . ' 面）', ky_stat_tags($x), ky_u_na($c['contract_to'])); }, ky_all('SELECT * FROM clients ORDER BY kana, name')), '依頼主はまだありません。', true) . '</div>'; ky_foot();
}
function ky_page_client(int $id): void
{
    $c = ky_get('clients', $id); if (!$c) { ky_404('依頼主が見つかりません'); return; }
    ky_begin($c['name'], 'clients', ky_a('直す', 'client_edit', array('id' => $id)) . ky_a('建物を足す', 'site_edit', array('client' => $id), 'btn sm')); echo ky_visit_note($c);
    echo '<div class="card"><dl class="meta"><dt>種類</dt><dd>' . ky_u_na(ky_client_kinds()[$c['kind']] ?? '') . '</dd><dt>窓口</dt><dd>' . ky_u_na($c['person']) . '</dd><dt>連絡先</dt><dd>' . ky_u_na(implode('　', array_filter(array($c['tel'], $c['email'], $c['address']), 'strlen'))) . '</dd><dt>依頼のきっかけ</dt><dd>' . ky_u_na(ky_origins()[$c['origin']] ?? '') . '</dd><dt>契約の中身</dt><dd>' . ky_u_na($c['contract']) . '</dd><dt>契約の期間</dt><dd>' . ky_u_na($c['contract_from']) . ' 〜 ' . ky_u_na($c['contract_to']) . '</dd><dt>社内のメモ</dt><dd>' . (nl2br(h($c['note'])) ?: '—') . '</dd></dl></div>';
    echo ky_card('建物', ky_site_table(ky_site_rows('s.client_id = ' . $id))); ky_foot();
}
function ky_page_client_edit(int $id): void
{
    $v = $id ? ky_get('clients', $id) : array(); if ($v === null) { ky_404('依頼主が見つかりません'); return; } $err = ''; $sp = ky_spec('client');
    if (ky_post() && isset($_POST['del']) && $id) { if (ky_one('SELECT id FROM sites WHERE client_id = ?', array($id))) $err = '建物のある依頼主は消せません。先に建物を消してください。'; else { ky_exec('DELETE FROM clients WHERE id = ?', array($id)); ky_flash('依頼主を消しました。'); ky_go(ky_u('clients')); return; } }
    elseif (ky_post()) { [$n, $err] = ky_read($sp, $_POST); if ($err === '' && $n['contract_from'] !== '' && $n['contract_to'] !== '' && $n['contract_to'] < $n['contract_from']) $err = '契約の終わりが、始まりより前になっています。'; if ($err === '') { if ($id) ky_update('clients', $id, $n); else $id = ky_insert('clients', $n); ky_flash('保存しました。'); ky_go(ky_u('client', array('id' => $id))); return; } $v = $n + $v; }
    ky_edit_form($id ? '依頼主を直す' : '依頼主を足す', $sp, $v, $err, $id ? 'この依頼主を消す' : '', 'clients');
}

/* ----- 建物・図 ----- */
function ky_site_table(array $ss): string
{
    return ky_table(array('建物', '面', '期限', ''), array_map(function ($s) { $x = ky_site_stat((int)$s['id']); return array('<a href="' . h(ky_u('site', array('id' => $s['id']))) . '"><b>' . h($s['name']) . '</b></a><br><span class="mut">' . h($s['cname']) . '</span>', $x['n'] . ' 面', $s['state'] === 'end' ? ky_tag('gray', '終わった') : ky_stat_tags($x), $s['state'] === 'use' ? ky_a('順に点検する', 'walk', array('site' => $s['id']), 'btn sm') : ''); }, $ss), '建物はまだありません。', true);
}
function ky_page_sites(): void { ky_begin('建物と面', 'sites', ky_office() ? ky_a('建物と面を CSV で入れる', 'import') . ky_a('CSV に書き出す', 'csv', array('t' => 'faces')) : ''); echo '<div class="card">' . ky_site_table(ky_site_rows('1=1')) . (ky_office() ? '<p class="mut">建物は、依頼主の画面の「建物を足す」から足します。</p>' : '') . '</div>'; ky_foot(); }
/** 図に使う画像（建物の配置図・面の写真）。いちばん新しいもの。 */
function ky_base_file(string $owner, int $id): ?array { return ky_one("SELECT * FROM files WHERE owner = ? AND owner_id = ? AND mime = 'image/jpeg' ORDER BY id DESC LIMIT 1", array($owner, $id)); }
function ky_base_img(?array $f, string $alt): string { return $f ? '<img src="' . h(ky_u('file', array('id' => $f['id'], 'v' => substr((string)$f['updated_at'], -8)))) . '" alt="' . h($alt) . '">' : '<div class="blank"></div>'; }
/** 建物の図。画像があればその上に、無ければ方眼の上に、面の印（番号）を置く。色は、最後の点検の判定。 */
function ky_map_html(int $site, bool $link): string
{
    $f = ky_base_file('site', $site); $o = '<div class="scroll-x"><div class="map" id="map">' . ky_base_img($f, '建物の図');
    foreach (ky_faces($site) as $t) { if ($t['x'] === null || $t['state'] !== 'live') continue; $v = ky_last_insp((int)$t['id']); $c = $v ? (ky_judges()[$v['judge']][1] ?? 'unknown') : 'unknown'; $o .= ($link ? '<a href="' . h(ky_u('face', array('id' => $t['id']))) . '"' : '<span') . ' class="pin s-' . $c . '" title="' . h(ky_fname($t)) . '" style="left:' . (float)$t['x'] . '%;top:' . (float)$t['y'] . '%">' . h($t['no']) . '</' . ($link ? 'a' : 'span') . '>'; }
    return $o . '</div></div><p class="mut">' . ky_tag('ok', '1') . ' 次の点検まで様子を見る　' . ky_tag('near', '1') . ' もう一度見る・近くで確かめる　' . ky_tag('ng', '1') . ' 建築士などに見てもらう・早く知らせる　' . ky_tag('gray', '1') . ' まだ点検していない' . ($f ? '' : '　図の画像がまだ無いので、方眼に置いています。') . '</p>';
}
/** 面の写真の上に、傷みの場所の印を置く。$cur=この回で観察を入れた場所の id（ほかは点線）。 */
function ky_face_html(array $t, ?array $cur = null): string
{
    $f = ky_base_file('face', (int)$t['id']); $o = '<div class="scroll-x"><div class="map" id="map">' . ky_base_img($f, ky_fname($t) . 'の全体の写真');
    foreach (ky_marks((int)$t['id']) as $m) { $l = $m['last']['level'] ?? ''; $c = $m['state'] === 'fixed' ? 'fixed' : (ky_levels()[$l][1] ?? 'unknown'); if ($cur !== null && !in_array((int)$m['id'], $cur, true) && $m['state'] !== 'fixed') $c = 'unknown'; $o .= '<a class="pin s-' . $c . '" href="' . h(ky_u('mark', array('id' => $m['id']))) . '" title="' . h(ky_mname($m)) . '" style="left:' . (float)$m['x'] . '%;top:' . (float)$m['y'] . '%">' . h($m['no']) . '</a>'; }
    return $o . '</div></div>' . ($f ? '' : '<p class="mut">この面の全体の写真がまだ無いので、方眼に置いています。同じ向きから撮った写真を1枚入れると、その上に場所を置けます。</p>');
}
function ky_page_site(int $id): void
{
    $s = ky_site_rows('s.id = ' . $id)[0] ?? null; if (!$s) { ky_404('建物が見つかりません'); return; } $of = ky_office(); $ts = ky_faces($id); $live = array_values(array_filter($ts, fn($t) => $t['state'] === 'live')); $gone = array_values(array_filter($ts, fn($t) => $t['state'] !== 'live'));
    ky_begin($s['name'], 'sites', ($s['state'] === 'use' ? ky_a('順に点検する', 'walk', array('site' => $id), 'btn sm') : '') . ky_a('飛行の記録を足す', 'flight_edit', array('site' => $id)) . ky_a('点検の用紙', 'print', array('f' => 'walk', 'site' => $id)) . ($of ? ky_a('面を足す', 'face_edit', array('site' => $id)) . ky_a('報告書', 'report', array('site' => $id)) . ky_a('建物を直す', 'site_edit', array('id' => $id)) : '')); if ($of) echo ky_visit_note($s);
    echo '<div class="card"><dl class="meta"><dt>依頼主</dt><dd>' . ($of ? '<a href="' . h(ky_u('client', array('id' => $s['client_id']))) . '">' . h($s['cname']) . '</a>' : h($s['cname'])) . '</dd><dt>住所</dt><dd>' . ky_u_na($s['address']) . '</dd><dt>構造・階数・建てた年</dt><dd>' . ky_u_na(ky_structs()[$s['struct']] ?? '') . '・' . ky_u_na($s['floors'] !== '' ? $s['floors'] . '階' : '') . '・' . ky_u_na($s['built']) . '</dd><dt>点検の間隔</dt><dd>' . ky_u_na(ky_every()[$s['every']][0] ?? '') . '</dd><dt>第12条の定期報告</dt><dd>' . ky_u_na(ky_teiki12()[$s['teiki12']] ?? '') . '</dd><dt>承諾</dt><dd>' . ky_u_na($s['agree']) . '</dd><dt>周りへの知らせ</dt><dd>' . ky_u_na($s['around']) . '</dd></dl>' . ($s['teiki12'] === 'yes' ? '<div class="note">定期報告の対象と聞いている建物です。この台帳の点検は、建築士・建築物調査員の調査と、特定行政庁への報告の代わりになりません。</div>' : '') . ($s['note'] !== '' ? '<div class="info">' . nl2br(h($s['note'])) . '</div>' : '') . '</div>';
    $nx = count(array_filter($live, fn($t) => $t['x'] === null)); echo '<div class="card"><h2>建物の図' . ($of ? '　' . ky_a('図と面の位置を直す', 'map', array('id' => $id)) : '') . '</h2>' . ky_map_html($id, true) . ($nx ? '<p class="mut">図に位置を入れていない面：' . $nx . '</p>' : '') . '</div>';
    $w = ky_works($id); if ($w) echo ky_card('まだ終わっていない直しと確かめ', ky_work_table($w, true)); echo ky_card('面の一覧（' . count($live) . ' 面）', ky_face_table($live)); $fl = ky_flights($id); if ($fl) echo ky_card('飛行の記録', ky_flight_table(array_slice($fl, 0, 8), false)); if ($gone) echo '<details class="box"><summary>無くなった面（' . count($gone) . '）</summary>' . ky_face_table($gone) . '</details>'; ky_foot();
}
function ky_face_table(array $ts): string
{
    return ky_table(array('面', '材料・前の塗り替え', '最後の判定', '次の期限'), array_map(function ($t) { $v = ky_last_insp((int)$t['id']); $n = count(array_filter(ky_marks((int)$t['id']), fn($m) => $m['state'] === 'open')); return array(ky_flink($t) . '<br><span class="mut">' . h($t['place']) . '</span>', ky_u_na($t['material']) . '<br><span class="mut">' . h($t['painted']) . '</span>', $v ? ky_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on'] . '　' . ky_result($v, $t['kind'])['text'] . ($n ? '・傷みの場所 ' . $n : '')) . '</span>' : ky_tag('unknown', 'まだ点検していない'), ky_due_cell(ky_due($t))); }, $ts), '面はまだありません。', true);
}
function ky_page_site_edit(int $id): void
{
    $v = $id ? ky_get('sites', $id) : array('state' => 'use', 'every' => 'y1'); $c = $v ? ky_get('clients', $id ? (int)$v['client_id'] : ky_get_i('client')) : null; if (!$c) { ky_404('建物か依頼主が見つかりません'); return; } $err = ''; $sp = ky_spec('site');
    if (ky_post() && isset($_POST['del']) && $id) { if (ky_one('SELECT id FROM faces WHERE site_id = ? UNION SELECT id FROM flights WHERE site_id = ?', array($id, $id))) $err = '面か飛行の記録のある建物は消せません。終わった建物は「いま」を「終わった」にしてください。'; else { ky_delete_files('site', $id); ky_exec('DELETE FROM reports WHERE site_id = ?', array($id)); ky_exec('DELETE FROM sites WHERE id = ?', array($id)); ky_flash('建物を消しました。'); ky_go(ky_u('client', array('id' => $c['id']))); return; } }
    elseif (ky_post()) { [$n, $err] = ky_read($sp, $_POST); if ($err === '') { if ($id) ky_update('sites', $id, $n); else $id = ky_insert('sites', $n + array('client_id' => (int)$c['id'])); ky_flash('保存しました。'); ky_go(ky_u('site', array('id' => $id))); return; } $v = $n + $v; }
    ky_edit_form($id ? '建物を直す' : '建物を足す', $sp, $v, $err, $id ? 'この建物を消す' : '', 'sites', $c['name']);
}
/** 図の上を押して、印の位置を決める小さなスクリプト。 */
function ky_pick_js(string $need = ''): string { return '<script>(function(){var m=document.getElementById("map"),d;m.addEventListener("click",function(e){if(e.target.closest("a.pin"))return;' . ($need !== '' ? 'if(document.getElementById("' . $need . '").value==="0")return;' : '') . 'var r=m.getBoundingClientRect(),x=(e.clientX-r.left)/r.width*100,y=(e.clientY-r.top)/r.height*100;document.getElementById("mx").value=x.toFixed(3);document.getElementById("my").value=y.toFixed(3);if(!d){d=document.createElement("span");d.className="pin new";d.textContent="ここ";m.appendChild(d)}d.style.left=x+"%";d.style.top=y+"%";m.dispatchEvent(new CustomEvent("picked"))})})()</script>'; }
function ky_page_map(int $id): void
{
    $s = ky_get('sites', $id); if (!$s) { ky_404('建物が見つかりません'); return; }
    if (ky_post()) {
        $t = ky_face((int)ky_post_s('face')); $x = ky_post_s('x'); $y = ky_post_s('y'); $q = array('id' => $id);
        if (!$t || (int)$t['site_id'] !== $id) ky_flash('面を選んでください。'); elseif (isset($_POST['off'])) { ky_update('faces', (int)$t['id'], array('x' => null, 'y' => null)); ky_flash(ky_fname($t) . ' の印を外しました。'); }
        elseif (!is_numeric($x) || !is_numeric($y) || $x < 0 || $x > 100 || $y < 0 || $y > 100) ky_flash('図の上の場所を押してから、保存してください。');
        else { ky_update('faces', (int)$t['id'], array('x' => round((float)$x, 3), 'y' => round((float)$y, 3))); ky_flash(ky_fname($t) . ' の位置を保存しました。'); $nx = array_values(array_filter(ky_faces($id), fn($z) => $z['x'] === null && $z['state'] === 'live')); if ($nx) $q['face'] = $nx[0]['id']; }
        ky_go(ky_u('map', $q)); return;
    }
    ky_begin($s['name'] . ' の図', 'sites', ky_a('建物に戻る', 'site', array('id' => $id))); $o = '<option value="0">（面を選ぶ）</option>'; foreach (ky_faces($id) as $t) if ($t['state'] === 'live') $o .= '<option value="' . $t['id'] . '"' . (ky_get_i('face') === (int)$t['id'] ? ' selected' : '') . '>' . h(ky_fname($t) . ($t['x'] === null ? '（位置なし）' : '')) . '</option>';
    echo '<div class="card">' . ky_map_html($id, false) . '<form method="post" class="bar">' . ky_csrf() . '<label class="mut">面を選び、図の上を押す <select name="face" id="mface">' . $o . '</select></label><input type="hidden" name="x" id="mx"><input type="hidden" name="y" id="my"><button class="btn sm">位置を保存</button><button class="btn gray sm" name="off" value="1">印を外す</button></form>' . ky_pick_js('mface') . '</div>';
    echo ky_card('図のファイル（配置図・立面図・上から撮った写真など。いちばん新しい画像を、上に出します。報告書にも載ります）', ky_files_block('site', $id) . ky_upload_form('site', $id, '例：屋根の伏図 2026年4月')); ky_foot();
}

/* ----- 順に点検する ----- */
/** この回の始まりの日。何日かに分けるときは、始めた日を入れる。 */
function ky_since(): string { $s = ky_date(ky_get_s('since')); return $s !== '' && $s <= ky_today() ? $s : ky_today(); }
/** この回でまだ点検していない面。 */
function ky_walk_left(int $site, string $since, int $after = 0): array
{
    $a = array(); $b = array(); $pass = $after === 0; foreach (ky_faces($site, true) as $t) { if ((int)$t['id'] === $after) { $pass = true; continue; } if (ky_one("SELECT id FROM insps WHERE face_id = ? AND status = '' AND done_on >= ?", array((int)$t['id'], $since))) continue; if ($pass) $a[] = $t; else $b[] = $t; } return array_merge($a, $b);
}
function ky_page_walk(): void
{
    $id = ky_get_i('site'); $s = ky_site_rows('s.id = ' . $id)[0] ?? null; if (!$s) { ky_404('建物が見つかりません'); return; } $since = ky_since(); $left = ky_walk_left($id, $since); $all = ky_faces($id, true); $ids = array_column($left, 'id');
    ky_begin('順に点検する　' . $s['name'], '', ky_a('建物を見る', 'site', array('id' => $id)) . ky_a('飛行の記録を足す', 'flight_edit', array('site' => $id))); if ($s['note'] !== '') echo '<div class="info">' . nl2br(h($s['note'])) . '</div>';
    echo '<div class="card"><p><b style="font-size:20px">残り ' . count($left) . ' 面</b>　<span class="mut">全部で ' . count($all) . ' 面</span></p>' . ($left ? '<p>' . ky_a('次の面を点検する（' . ky_fname($left[0]) . '）', 'insp_edit', array('face' => $left[0]['id'], 'walk' => $since), 'btn') . '</p>' : ($all ? '<div class="ok-msg">この回の点検が全部入りました。</div>' : '')) . '<form class="bar"><input type="hidden" name="p" value="walk"><input type="hidden" name="site" value="' . $id . '"><label class="mut">この回を始めた日 <input type="text" name="since" value="' . h($since) . '" style="width:150px"></label><button class="btn gray sm">変える</button></form></div>';
    echo '<div class="card">' . ky_table(array('面', '前の判定', 'この回', ''), array_map(function ($t) use ($ids, $since) { $on = !in_array($t['id'], $ids); $v = ky_last_insp((int)$t['id']); return array(ky_flink($t) . '<br><span class="mut">' . h($t['place']) . '</span>', $v ? ky_judge_tag($v['judge']) . '<br><span class="mut">' . h($v['done_on']) . '</span>' : '—', $on ? ky_tag('ok', '点検した') : ky_tag('unknown', 'まだ'), $on ? ky_a('傷みの場所', 'marks', array('id' => $v['id'])) : ky_a('点検する', 'insp_edit', array('face' => $t['id'], 'walk' => $since), 'btn sm')); }, $all), '面はまだありません。', true) . '</div>'; ky_foot();
}

/* ----- 面 ----- */
function ky_page_face(int $id): void
{
    $t = ky_face($id); if (!$t) { ky_404('面が見つかりません'); return; } $of = ky_office(); $live = $t['state'] === 'live'; $v = ky_last_insp($id); $vs = ky_all('SELECT * FROM insps WHERE face_id = ? ORDER BY done_on DESC, id DESC', array($id)); $ms = ky_marks($id);
    ky_begin($t['sname'] . '　' . ky_fname($t), 'sites', ($live ? ky_a('点検を入れる', 'insp_edit', array('face' => $id), 'btn sm') : '') . ($of ? ky_a('直し・確かめを足す', 'work_edit', array('face' => $id)) . ky_a('面の台帳を印刷', 'print', array('f' => 'face', 'id' => $id)) . ky_a('直す', 'face_edit', array('id' => $id)) : ''));
    echo '<div class="grid2"><div class="card"><dl class="meta"><dt>建物</dt><dd><a href="' . h(ky_u('site', array('id' => $t['site_id']))) . '">' . h($t['sname']) . '</a>' . ($t['place'] !== '' ? '　' . h($t['place']) : '') . '</dd><dt>種類・向き</dt><dd>' . h(ky_face_kinds()[$t['kind']][0]) . '・' . ky_u_na(ky_dirs()[$t['dir']] ?? '') . '</dd><dt>材料</dt><dd>' . ky_u_na($t['material']) . '</dd><dt>おおよその広さ</dt><dd>' . ky_u_na($t['area'] !== '' ? $t['area'] . ' m2' : '') . '</dd><dt>前の塗り替え・葺き替え</dt><dd>' . ky_u_na($t['painted']) . '</dd><dt>下にあるもの</dt><dd>' . ky_u_na(ky_multi_text($t['below'], ky_below())) . '</dd></dl>' . ($t['note'] !== '' ? '<div class="info">' . nl2br(h($t['note'])) . '</div>' : '') . '</div><div class="card"><h2>いま</h2>';
    if (!$live) echo '<p>' . ky_tag('gray', ky_states()[$t['state']]) . ' ' . h($t['removed_on']) . '<br>' . h($t['removed_why']) . '</p>'; elseif ($v) echo '<p>' . ky_judge_tag($v['judge']) . '<br>' . ky_result_tag($v, $t['kind']) . '</p><p>' . nl2br(h($v['findings'])) . '</p><p class="mut">' . h($v['done_on'] . '　' . $v['person'] . '　' . ky_multi_text($v['how'], ky_hows())) . '</p>'; else echo '<p>' . ky_tag('unknown', 'まだ点検していません') . '</p>';
    if ($live) echo '<h3>次の期限</h3><p>' . ky_due_cell(ky_due($t)) . '</p>'; echo '</div></div>';
    echo '<div class="card"><h2>傷みの場所</h2>' . ky_face_html($t) . ky_table(array('場所', '最後に見たとき', '見比べ', ''), array_map(fn($m) => array('<a href="' . h(ky_u('mark', array('id' => $m['id']))) . '"><b>' . h(ky_mname($m)) . '</b></a><br><span class="mut">' . h($m['part']) . '</span>', $m['last'] ? ky_level_tag($m['last']['level']) . '<br><span class="mut">' . h($m['last']['done_on'] . '　' . $m['last']['size']) . '</span>' : '—', $m['last'] ? ky_change_tag($m['last']['change']) : '—', ky_a('写真を見比べる', 'mark', array('id' => $m['id']))), $ms), '傷みの場所はまだありません。点検を入れたあと「傷みの場所」で足します。', true) . '</div>';
    echo ky_card('直し・確かめの経過', ky_work_table(ky_works(0, $id, false), false)) . ky_card('点検の記録', ky_insp_table($vs, false));
    echo ky_card('面の全体の写真（毎回同じ向きから撮ったもの。いちばん新しい写真の上に、傷みの場所を置きます）', ky_files_block('face', $id) . ($of ? ky_upload_form('face', $id, '例：南の道から・全体') : '')); ky_foot();
}
function ky_check_face(array $v, int $site, int $id = 0): string
{
    if (ky_one('SELECT id FROM faces WHERE site_id = ? AND no = ? AND id <> ?', array($site, $v['no'], $id))) return 'この建物に、同じ番号の面があります。';
    if ($v['state'] !== 'live' && $v['removed_on'] === '') return '無くなった面には、その日を入れてください。'; if ($v['state'] === 'live' && $v['removed_on'] !== '') return '無くなった日が入っています。「面の状態」を確かめてください。'; if ($v['removed_on'] > ky_today()) return '無くなった日が、今日より後になっています。';
    if ($v['removed_on'] !== '' && $id && ($m = ky_one("SELECT MAX(done_on) d FROM insps WHERE face_id = ? AND status = ''", array($id))['d'] ?? '') && $m > $v['removed_on']) return 'この日より後（' . $m . '）に、点検の記録があります。日付を確かめてください。';
    if ($id && ($o = ky_get('faces', $id)) && ky_face_kinds()[$o['kind']][1] !== ky_face_kinds()[$v['kind']][1] && ky_one('SELECT id FROM insps WHERE face_id = ?', array($id))) return '点検の記録がある面は、種類を変えられません（点検の項目が変わるため）。別の面として足してください。'; return '';
}
function ky_page_face_edit(int $id): void
{
    $v = $id ? ky_get('faces', $id) : array('site_id' => ky_get_i('site'), 'state' => 'live', 'below' => '[]'); $s = $v ? ky_get('sites', (int)$v['site_id']) : null; if (!$s) { ky_404('面か建物が見つかりません'); return; } $err = ''; $sp = ky_spec('face'); $sid = (int)$s['id'];
    if (ky_post() && isset($_POST['del']) && $id) { if (ky_count('SELECT (SELECT COUNT(*) FROM insps WHERE face_id = ?) + (SELECT COUNT(*) FROM works WHERE face_id = ?)', array($id, $id))) $err = '点検や直しの記録がある面は消せません。無くなった面は「面の状態」を変えてください（記録は残ります）。'; else { ky_delete_files('face', $id); ky_exec('DELETE FROM faces WHERE id = ?', array($id)); ky_flash('面を消しました。'); ky_go(ky_u('site', array('id' => $sid))); return; } }
    elseif (ky_post()) {
        [$n, $err] = ky_read($sp, $_POST); $n['below'] = ky_read_multi($_POST['below'] ?? null, ky_below()); if ($err === '') $err = ky_check_face($n, $sid, $id);
        if ($err === '') { if ($id) ky_update('faces', $id, $n); else $id = ky_insert('faces', $n + array('site_id' => $sid)); ky_flash('保存しました。'); ky_go(isset($_POST['more']) ? ky_u('face_edit', array('site' => $sid)) : ky_u('face', array('id' => $id))); return; } $v = $n + $v;
    }
    ky_begin($id ? '面を直す' : '面を足す', 'sites', '', $err);
    echo '<div class="card"><p class="mut">' . h($s['name']) . '</p><form method="post">' . ky_csrf() . ky_fields($sp, $v) . '<h3 class="g" style="margin-top:12px">この面の下にあるもの（物が落ちたら届く所）</h3>' . ky_multi_boxes('below', ky_below(), (string)$v['below']);
    echo '<p class="bar" style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button>' . ($id ? '' : '<button class="btn gray" name="more" value="1">保存して次の面を足す</button>') . '</p></form>' . ($id ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。よろしいですか？\')">' . ky_csrf() . '<button class="btn gray sm" name="del" value="1">この面を消す</button></form>' : '') . '</div>'; ky_foot();
}

/* ----- 点検の記録 ----- */
function ky_can_edit(array $v): bool { return ky_office() || (($v['status'] ?? '') === '' && (int)$v['user_id'] === (int)ky_me()['id'] && ($v['done_on'] ?? $v['flown_on']) >= ky_add_days(ky_today(), -KY_FIELD_EDIT_DAYS)); }
function ky_insp_table(array $vs, bool $who): string
{
    return ky_table(array_merge(array('点検した日'), $who ? array('面') : array(), array('判定', '見えたこと', '見た方法・人', '')), array_map(function ($v) use ($who) {
        $t = ky_face((int)$v['face_id']); $r = ky_result($v, $t['kind']); $nf = ky_count("SELECT (SELECT COUNT(*) FROM files WHERE owner = 'insp' AND owner_id = ?) + (SELECT COUNT(*) FROM files f JOIN obs o ON f.owner = 'obs' AND f.owner_id = o.id WHERE o.insp_id = ?)", array((int)$v['id'], (int)$v['id'])); $no = ky_count('SELECT COUNT(*) FROM obs WHERE insp_id = ?', array((int)$v['id'])); $d = '<b class="nw">' . h($v['done_on']) . '</b>';
        return array_merge(array((ky_can_edit($v) ? '<a href="' . h(ky_u('insp_edit', array('id' => $v['id']))) . '">' . $d . '</a>' : $d) . '<br><span class="mut">' . h(ky_insp_kinds()[$v['kind']] ?? '') . '</span>' . ($v['status'] === 'draft' ? '<br>' . ky_tag('draft', 'AI の下書き') : '')), $who ? array(ky_flink($t) . '<br><span class="mut">' . h($t['sname']) . '</span>') : array(), array(ky_judge_tag($v['judge']) . ($v['next_on'] !== '' ? '<br><span class="mut">次 ' . h($v['next_on']) . '</span>' : ''), ky_result_tag($v, $t['kind']) . ($r['found'] ? '<br>' . h(implode('、', $r['found'])) : ''), h(ky_multi_text($v['how'], ky_hows())) . '<br><span class="mut">' . h($v['person']) . ((int)$v['flight_id'] ? '・飛行の記録あり' : '') . '</span>', $v['status'] === '' ? ky_a('傷みの場所 ' . $no . '・写真 ' . $nf, 'marks', array('id' => $v['id'])) : '')); }, $vs), '点検の記録はまだありません。', true);
}
function ky_page_insps(): void
{
    $ym = ky_ym(ky_get_s('ym')); $sid = ky_get_i('site'); $w = '1=1'; $a = array(); if ($ym !== '') { $w .= ' AND substr(i.done_on, 1, 7) = ?'; $a[] = $ym; } if ($sid) { $w .= ' AND t.site_id = ?'; $a[] = $sid; } $vs = ky_all("SELECT i.* FROM insps i JOIN faces t ON t.id = i.face_id WHERE $w ORDER BY i.done_on DESC, i.id DESC LIMIT 300", $a);
    ky_begin('点検の記録', 'insps', ky_office() ? ky_a('CSV に書き出す', 'csv', array('t' => 'insps')) . ky_a('傷みの場所の CSV', 'csv', array('t' => 'marks')) : ''); echo '<form class="bar"><input type="hidden" name="p" value="insps"><select name="site" aria-label="建物"><option value="0">すべての建物</option>'; foreach (ky_site_rows('1=1') as $s) echo '<option value="' . $s['id'] . '"' . ((int)$s['id'] === $sid ? ' selected' : '') . '>' . h($s['name']) . '</option>'; echo '</select><input type="text" name="ym" value="' . h($ym) . '" placeholder="年月（2026-04）" aria-label="年月" style="max-width:170px"><button class="btn sm">しぼる</button></form><div class="card">' . ky_insp_table($vs, true) . (count($vs) === 300 ? '<p class="mut">新しい 300 件までを出しています。建物か年月でしぼってください。</p>' : '') . '</div>'; ky_foot();
}
function ky_page_insp_edit(int $id): void
{
    $v0 = $id ? ky_get('insps', $id) : null; $t = $id && !$v0 ? null : ky_face($v0 ? (int)$v0['face_id'] : ky_get_i('face')); if (!$t) { ky_404($id ? '記録が見つかりません' : '面が見つかりません'); return; } $fid = (int)$t['id']; $of = ky_office(); $err = ''; $draft = $v0 && $v0['status'] === 'draft'; $walk = ky_date(ky_get_s('walk')); $me = ky_me();
    if ($v0 && !ky_can_edit($v0)) { ky_404('この記録は、事務の人だけが直せます（現場担当が直せるのは、自分が入れた ' . KY_FIELD_EDIT_DAYS . '日以内の記録です）', 403); return; } if (!$v0 && $t['state'] !== 'live') { ky_404('この面は「' . ky_states()[$t['state']] . '」なので、点検を入れられません', 409); return; }
    $prev = ky_last_insp($fid, '', $id); $v = $v0 ?? array('done_on' => ky_today(), 'kind' => 'teiki', 'checks' => '{}', 'notes' => '{}', 'how' => '[]', 'flight_id' => 0); $once = ky_once(); $back = fn() => ky_u('face', array('id' => $fid)); $sp = array_merge(ky_spec('insp'), ky_spec('insp2'));
    if (ky_post() && isset($_POST['del']) && $v0) {
        if (!$of) { ky_404('記録を消せるのは、事務の人だけです', 403); return; } ky_db()->beginTransaction(); $err = ky_insp_delete($id); ky_db()->commit(); if ($err === '') { ky_flash('記録を消しました。'); ky_go($back()); return; }
    } elseif (ky_post()) {
        if (!$v0 && ($x = ky_one('SELECT id FROM insps WHERE once = ?', array($once)))) { ky_flash('この記録は、もう保存されています。'); ky_go(ky_u('marks', array('id' => $x['id']))); return; }   // 同じ画面から2回送られた
        [$n, $err] = ky_read($sp, $_POST); $n += ky_read_checks($_POST['ck'] ?? null, $_POST['nt'] ?? null, $t['kind']); $n['how'] = ky_read_multi($_POST['how'] ?? null, ky_hows()); $n['flight_id'] = (int)ky_post_s('flight_id') ?: null; if ($err === '') $err = ky_check_insp($n, $t); if ($err === '' && $v0 && $v0['done_on'] !== $n['done_on'] && ky_one('SELECT id FROM obs WHERE insp_id = ?', array($id))) $err = '傷みの場所の見比べが入っている記録は、点検した日を変えられません（前の回との順番が変わるため）。'; if ($err === '') $err = ky_clear_error($_FILES['photo'] ?? null);
        if ($err === '') {
            $n['status'] = ''; if (!$v0 || $draft) { $n['user_id'] = (int)$me['id']; $n['person'] = $draft && $v0['person'] !== '' ? $v0['person'] : $me['name']; } $db = ky_db(); $db->beginTransaction();
            try { if ($v0) ky_update('insps', $id, $n); else $id = ky_insert('insps', $n + array('face_id' => $fid, 'once' => $once)); $msg = ky_sync_work($id); $db->commit(); }
            catch (PDOException $e) { $db->rollBack(); if (!$v0 && ky_one('SELECT id FROM insps WHERE once = ?', array($once))) { ky_flash('この記録は、もう保存されています。'); ky_go($back()); return; } throw $e; }
            $fe = ky_save_files('insp', $id, $_FILES['photo'] ?? array(), ky_post_s('cap', 120), isset($_POST['pub']) ? 1 : 0); ky_flash(trim(ky_fname($t) . ' の点検を保存しました。' . ky_result(ky_get('insps', $id), $t['kind'])['text'] . '。' . ($fe !== '' ? '【写真】' . $fe . ' ' : '') . $msg)); $q = $walk !== '' ? array('walk' => $walk) : array();
            if ($walk !== '' && isset($_POST['next'])) { $l = ky_walk_left((int)$t['site_id'], $walk, $fid); ky_go($l ? ky_u('insp_edit', array('face' => $l[0]['id'], 'walk' => $walk)) : ky_u('walk', array('site' => $t['site_id'], 'since' => $walk))); } else ky_go(ky_u('marks', array('id' => $id) + $q)); return;
        }
        $v = $n + $v;
    }
    $ck = ky_json((string)$v['checks']); $nt = ky_json((string)$v['notes']); $pc = $prev ? ky_json((string)$prev['checks']) : array(); $pn = $prev ? ky_json((string)$prev['notes']) : array(); ky_head('点検の記録｜' . KY_NAME); ky_top('insps'); echo ky_msgs(ky_flash(), '');
    echo '<style>.it{border-top:1px solid var(--line);padding:10px 0}.it>b{display:block;margin-bottom:6px}.seg{display:grid;grid-template-columns:repeat(auto-fit,minmax(118px,1fr));gap:6px}.seg label{position:relative;display:block}.seg input{position:absolute;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}.seg span{display:flex;align-items:center;justify-content:center;text-align:center;min-height:46px;border:2px solid var(--line);border-radius:11px;padding:6px 5px;font-size:13.5px;font-weight:800;line-height:1.35;background:#fff;color:var(--mut)}.seg input:focus-visible+span{outline:3px solid #d79a7c}.seg input:checked+span{border-color:#8a949b;background:#eef0f2;color:var(--ink)}.seg input[data-k=none]:checked+span{border-color:#2f8a4a;background:#e7f5ea;color:#1c5e2c}.seg input[data-k=c]:checked+span{border-color:#c79a2a;background:#fff4d6;color:#7a5200}.seg input[data-k=d]:checked+span{border-color:#c03b3b;background:#fdeaea;color:#a11d1d}.it textarea{min-height:54px;margin-top:8px}@media(max-width:760px){.seg{grid-template-columns:repeat(2,minmax(0,1fr))}.save{position:sticky;bottom:0;background:#fff;padding:10px 0;margin:0;border-top:1px solid var(--line);z-index:3}.save .btn{flex:1}}</style>';
    echo '<p class="mut"><a href="' . h($back()) . '">' . h($t['sname'] . '　' . ky_fname($t)) . '</a>　' . h($t['place']) . ($walk !== '' ? '　残り ' . count(ky_walk_left((int)$t['site_id'], $walk)) . ' 面' : '') . '</p><div class="card"><h1>' . h(ky_fname($t)) . '　' . ($v0 ? '点検の記録を直す' : '点検を入れる') . '</h1>' . ky_msgs('', $err);
    if ($draft) echo '<div class="note">これは AI の下書き（' . h($v0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、期限・報告・直しの一覧に入りません。</div>'; if ($t['note'] !== '') echo '<div class="info">' . nl2br(h($t['note'])) . '</div>';
    if ($prev) echo '<div class="info">前の点検（' . h($prev['done_on']) . '）：' . h(ky_judges()[$prev['judge']][0] ?? '') . '・' . h(ky_result($prev, $t['kind'])['text']) . ($prev['findings'] !== '' ? '<br>' . nl2br(h($prev['findings'])) : '') . '</div>';
    $fo = '<option value="0">（つなげない・ドローンを使っていない）</option>'; foreach (ky_all("SELECT * FROM flights WHERE site_id = ? AND state = 'done' ORDER BY flown_on DESC, t_from DESC LIMIT 60", array((int)$t['site_id'])) as $f) $fo .= '<option value="' . $f['id'] . '"' . ((int)$v['flight_id'] === (int)$f['id'] ? ' selected' : '') . '>' . h($f['flown_on'] . ' ' . $f['t_from'] . ' ' . $f['pilot']) . '</option>';
    echo '<form method="post" enctype="multipart/form-data" data-once>' . ky_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . ky_fields(ky_spec('insp'), $v) . '<h3 class="g" style="margin-top:12px">見た方法</h3>' . ky_multi_boxes('how', ky_hows(), (string)$v['how']) . '<label class="f" for="flight_id">この写真を撮った飛行の記録</label><select id="flight_id" name="flight_id">' . $fo . '</select><p class="mut" style="margin-top:10px">押していない項目は「未確認」のまま残り、「なし」には数えません。見えないのに推し量って選ばないでください。</p>';
    foreach (ky_items_of($t['kind']) as $k => $x) {
        $cur = (string)($ck[$k] ?? ''); $pm = (string)($pc[$k] ?? ''); $op = array('none' => 'なし') + $x['c'] + array('na' => '見られない', '' => '未確認');
        echo '<div class="it" data-k="' . $k . '"><b id="l_' . $k . '">' . h($x['t']) . '</b>' . (isset($x['c'][$pm]) ? '<p class="mut">前の点検：' . h($x['c'][$pm] . (isset($pn[$k]) ? '（' . $pn[$k] . '）' : '')) . '</p>' : '') . '<div class="seg" role="radiogroup" aria-labelledby="l_' . $k . '">';
        foreach ($op as $m => $z) echo '<label><input type="radio" name="ck[' . $k . ']" value="' . h($m) . '" data-k="' . (isset($x['c'][$m]) ? ($m === 's' ? 'c' : 'd') : ($m === 'none' ? 'none' : 'na')) . '"' . ($cur === (string)$m ? ' checked' : '') . '><span>' . h($z) . '</span></label>';
        echo '</div><textarea name="nt[' . $k . ']" aria-label="' . h($x['t']) . 'のようす" placeholder="どこに・どのくらい（見られなかったときは理由）"' . (isset($x['c'][$cur]) || $cur === 'na' || isset($nt[$k]) ? '' : ' hidden') . '>' . h($nt[$k] ?? '') . '</textarea></div>';
    }
    echo ky_fields(ky_spec('insp2'), $v) . '<h3 class="g" style="margin-top:14px">この面の写真（傷みの場所ごとの写真は、保存した次の画面で入れます）</h3>' . ky_photo_inputs('写真の説明（例：南の面の全体）');
    echo '<p class="save bar" style="margin-top:14px"><button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存して傷みの場所へ') . '</button>' . ($walk !== '' && !$v0 ? '<button class="btn gray" name="next" value="1">保存して次の面へ</button>' : '') . '</p></form>';
    if ($v0) { echo '<h3>付いている写真</h3>' . ky_files_block('insp', $id); if ($of) echo '<form method="post" onsubmit="return confirm(\'この記録と写真を消します。元に戻せません。\')" style="margin-top:14px">' . ky_csrf() . '<button class="btn gray sm" name="del" value="1">' . ($draft ? 'この下書きを捨てる' : 'この記録を消す') . '</button></form>'; }
    echo '</div>' . ky_shrink_js() . ky_once_js() . '<script>document.querySelectorAll(".it").forEach(function(d){d.addEventListener("change",function(e){if(e.target.type!=="radio")return;var t=d.querySelector("textarea"),k=e.target.dataset.k;t.hidden=!(k==="c"||k==="d"||e.target.value==="na"||t.value!=="")})})</script>'; ky_foot();
}

/* ----- 傷みの場所（点検の回ごと） ----- */
/** 1回の点検の、傷みの場所。前からある場所を1つずつ見比べ、新しい場所は面の写真の上を押して足す。 */
function ky_page_marks(int $id): void
{
    $v = ky_get('insps', $id); if (!$v || $v['status'] !== '') { ky_404('点検の記録が見つかりません'); return; } $t = ky_face((int)$v['face_id']); $edit = ky_can_edit($v); $err = ''; $walk = ky_date(ky_get_s('walk')); $q = array('id' => $id) + ($walk !== '' ? array('walk' => $walk) : array()); $mid = ky_get_i('m'); $new = array('kind' => '', 'part' => '', 'level' => '', 'change' => 'first', 'size' => '', 'note' => ''); $sent = null;
    if (ky_post()) {
        if (!$edit) { ky_404('この記録は、事務の人だけが直せます', 403); return; }
        if (isset($_POST['del_obs'])) { $o = ky_get('obs', (int)ky_post_s('del_obs')); if ($o && (int)$o['insp_id'] === $id) { ky_db()->beginTransaction(); ky_obs_delete((int)$o['id']); ky_db()->commit(); ky_flash('この回の観察を消しました。'); } ky_go(ky_u('marks', $q)); return; }
        $mid = (int)ky_post_s('mark'); [$a, $err] = ky_read(ky_spec('mark'), $_POST); [$b, $e2] = ky_read(ky_spec('obs'), $_POST); if ($err === '') $err = $e2; if ($err === '') $err = ky_clear_error($_FILES['photo'] ?? null);
        if ($err === '') { $db = ky_db(); $db->beginTransaction(); [$m, $oid, $err] = ky_obs_save($v, $mid, $a, $b, ky_post_s('x'), ky_post_s('y')); if ($err === '') $db->commit(); else $db->rollBack(); if ($err === '') { $fe = ky_save_files('obs', $oid, $_FILES['photo'] ?? array(), ky_post_s('cap', 120), isset($_POST['pub']) ? 1 : 0); ky_flash(ky_mname(ky_get('marks', $m)) . ' を保存しました。' . ($fe !== '' ? '【写真】' . $fe : '')); ky_go(ky_u('marks', $q)); return; } }
        $sent = $a + $b;
    }
    $ms = ky_marks((int)$t['id']); $now = array(); foreach ($ms as $m) if ($o = ky_one('SELECT * FROM obs WHERE mark_id = ? AND insp_id = ?', array((int)$m['id'], $id))) $now[(int)$m['id']] = $o; $left = array_values(array_filter($ms, fn($m) => $m['state'] === 'open' && !isset($now[(int)$m['id']]) && $m['last'] && $m['last']['done_on'] <= $v['done_on']));
    ky_begin('傷みの場所　' . ky_fname($t) . '　' . $v['done_on'], 'insps', ky_a('面の台帳', 'face', array('id' => $t['id'])) . ($edit ? ky_a('点検の記録を直す', 'insp_edit', array('id' => $id)) : '') . ($walk !== '' ? ky_a('次の面へ', 'walk', array('site' => $t['site_id'], 'since' => $walk), 'btn sm') : ''), $err);
    echo '<div class="card"><p class="mut">' . h($t['sname'] . '　' . $t['place']) . '</p>' . ky_face_html($t, array_map('intval', array_keys($now))) . '<p class="mut">色のついた番号はこの回で見た場所、灰色はまだ見ていない場所、点線は直した場所です。</p></div>';
    if ($left) echo ky_card('この回でまだ見比べていない場所', ky_table(array('場所', '前に見たとき', ''), array_map(fn($m) => array('<b>' . h(ky_mname($m)) . '</b><br><span class="mut">' . h($m['part']) . '</span>', ky_level_tag($m['last']['level']) . ' ' . h($m['last']['done_on'] . '　' . $m['last']['size']), $edit ? ky_a('見比べて入れる', 'marks', $q + array('m' => $m['id']), 'btn sm') : ''), $left), '', true));
    if ($now) echo ky_card('この回で見た場所', ky_table(array('場所', '程度', '見比べ', '写真', ''), array_map(function ($m) use ($now, $q, $edit) { $o = $now[(int)$m['id']]; return array('<a href="' . h(ky_u('mark', array('id' => $m['id']))) . '"><b>' . h(ky_mname($m)) . '</b></a><br><span class="mut">' . h($m['part']) . '</span>', ky_level_tag($o['level']) . '<br><span class="mut">' . h($o['size']) . '</span>', ky_change_tag($o['change']) . ($o['note'] !== '' ? '<br>' . nl2br(h($o['note'])) : ''), count(ky_files('obs', (int)$o['id'])) . ' 枚', $edit ? ky_a('直す・写真を足す', 'marks', $q + array('m' => $m['id'])) . ' <form method="post" style="display:inline" onsubmit="return confirm(\'この回の観察と写真を消します。\')">' . ky_csrf() . '<button class="lnk" name="del_obs" value="' . $o['id'] . '">消す</button></form>' : ''); }, array_values(array_filter($ms, fn($m) => isset($now[(int)$m['id']])))), '', true));
    if (!$edit) { ky_foot(); return; }
    $m = $mid ? ky_get('marks', $mid) : null; if ($m && (int)$m['face_id'] !== (int)$t['id']) $m = null; $o = $m ? ($now[(int)$m['id']] ?? null) : null; $pv = $m ? ky_obs_prev((int)$m['id'], $v) : null; $val = $sent ?? ($o ? $o + $m : ($m ? array('kind' => $m['kind'], 'part' => $m['part'], 'change' => $pv ? '' : 'first') : $new)); if ($m && $o && !$sent) { $val['kind'] = $m['kind']; $val['part'] = $m['part']; $val['note'] = $o['note']; }
    echo '<div class="card" id="add"><h2>' . ($m ? h(ky_mname($m)) . ' をこの回で見る' : '新しい場所を足す（上の写真の、傷みの所を押す）') . '</h2>';
    if ($pv) { echo '<div class="info">前に見たとき（' . h($pv['done_on']) . '）：' . h(ky_levels()[$pv['level']][0] ?? '') . '　' . h($pv['size']) . ($pv['note'] !== '' ? '<br>' . nl2br(h($pv['note'])) : '') . '</div>'; echo ky_files_block('obs', (int)$pv['id'], false); }
    echo '<form method="post" enctype="multipart/form-data" data-once>' . ky_csrf() . '<input type="hidden" name="mark" value="' . ($m ? $m['id'] : 0) . '"><input type="hidden" name="x" id="mx" value="' . h(ky_post_s('x')) . '"><input type="hidden" name="y" id="my" value="' . h(ky_post_s('y')) . '">' . ($m ? '' : '<p id="picked" class="mut">まだ場所を押していません。</p>') . ky_fields(ky_spec('mark'), $val) . ky_fields(ky_spec('obs'), $val) . '<h3 class="g" style="margin-top:12px">この場所の写真（前と同じ向き・同じ近さで撮ると見比べやすい）</h3>' . ky_photo_inputs('写真の説明（例：右から3枚目の割れ）') . '<p class="bar" style="margin-top:12px"><button class="btn" name="save" value="1">この場所を保存する</button>' . ($m ? ky_a('新しい場所を足す', 'marks', $q, 'btn gray') : '') . '</p></form>' . ($o ? '<h3>この回の写真</h3>' . ky_files_block('obs', (int)$o['id']) : '') . '</div>' . ky_shrink_js() . ky_once_js();
    if (!$m) echo ky_pick_js() . '<script>document.getElementById("map").addEventListener("picked",function(){document.getElementById("picked").textContent="場所を押しました。下の欄を入れて保存してください。"})</script>'; ky_foot();
}
/** 1つの場所の、点検の回ごとの写真と程度の見比べ。 */
function ky_page_mark(int $id): void
{
    $m = ky_get('marks', $id); if (!$m) { ky_404('場所が見つかりません'); return; } $t = ky_face((int)$m['face_id']); $ob = array_reverse(ky_obs_list($id));
    ky_begin(ky_mname($m), 'sites', ky_a('面の台帳', 'face', array('id' => $t['id']))); echo '<p class="mut">' . h($t['sname'] . '　' . ky_fname($t) . '　' . $m['part']) . '　' . ($m['state'] === 'fixed' ? ky_tag('ok', '直した場所') : ky_tag('near', '見ている場所')) . '</p><div class="cmp">';
    foreach ($ob as $o) echo '<div class="card"><h2>' . h($o['done_on']) . '</h2><p>' . ky_level_tag($o['level']) . ' ' . ky_change_tag($o['change']) . '</p><p>' . h($o['size']) . ($o['note'] !== '' ? '<br>' . nl2br(h($o['note'])) : '') . '</p><p class="mut">' . h($o['person'] . '　' . ky_multi_text($o['how'], ky_hows())) . '</p>' . ky_files_block('obs', (int)$o['id']) . '</div>';
    echo '</div><style>.cmp{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px;align-items:start}.cmp .card{margin:0}.cmp .photos{grid-template-columns:minmax(0,1fr)}.cmp .photos img{height:auto;max-height:340px;object-fit:contain;background:#eee}</style><p class="mut">写真は、撮った向き・近さ・光で見え方が変わります。広がったかどうかは見た目の見比べで、測った値ではありません。</p>'; ky_foot();
}

/* ----- 直しと確かめ・期限 ----- */
function ky_work_table(array $a, bool $who): string
{
    $c = array('plan' => 'near', 'asked' => 'near', 'ok' => 'near', 'done' => 'ok', 'no' => 'gray');
    return ky_table(array_merge($who ? array('面') : array(), array('種類', 'すること・したこと', '進み具合', '')), array_map(function ($w) use ($who, $c) {
        $act = ky_office() ? ky_a('開く', 'work_edit', array('id' => $w['id'])) : ($w['state'] === 'ok' && in_array($w['kind'], array('oukyu', 'chikaku', 'keika', 'other'), true) ? ky_a('済みにする', 'work_done', array('id' => $w['id']), 'btn sm') : ''); $day = $w['state'] === 'done' ? $w['done_on'] : ($w['plan_on'] !== '' ? '予定 ' . $w['plan_on'] : ($w['told_on'] !== '' ? '伝えた ' . $w['told_on'] : ''));
        return array_merge($who ? array(ky_flink($w, 'face_id') . '<br><span class="mut">' . h($w['sname'] . ' ' . $w['place']) . '</span>') : array(), array(ky_tag(in_array($w['kind'], array('oukyu', 'expert'), true) && ky_work_open($w) ? 'ng' : 'gray', ky_work_kinds()[$w['kind']][0] ?? '') . ($w['contract'] !== '' ? '<br><span class="mut">' . h(ky_contracts()[$w['contract']]) . '</span>' : ''), h(mb_strimwidth($w['what'], 0, 200, '…')) . ($w['result'] !== '' ? '<br><span class="mut">結果：' . h(mb_strimwidth($w['result'], 0, 200, '…')) . '</span>' : ''), ky_tag($c[$w['state']] ?? 'gray', ky_work_states()[$w['state']] ?? '') . '<br><span class="mut nw">' . h($day) . '</span>' . ($w['after_on'] !== '' ? '<br><span class="mut nw">直したあとを見る ' . h($w['after_on']) . '</span>' : ''), $act)); }, $a), '直しと確かめの記録はありません。', true);
}
function ky_page_works(): void
{
    $all = ky_get_s('all') === '1'; $a = ky_works(ky_get_i('site'), 0, !$all); ky_begin('直しと確かめ', 'works', ky_a($all ? '終わっていないものだけ' : '終わったものも出す', 'works', $all ? array() : array('all' => 1)) . (ky_office() ? ky_a('CSV に書き出す', 'csv', array('t' => 'works')) : '')); echo '<div class="card">' . ky_work_table(array_slice($a, 0, 300), true) . (count($a) > 300 ? '<p class="mut">300 件までを出しています。</p>' : '') . '</div>'; ky_foot();
}
function ky_page_work_edit(int $id): void
{
    $w0 = $id ? ky_get('works', $id) : null; $t = $id && !$w0 ? null : ky_face($w0 ? (int)$w0['face_id'] : ky_get_i('face')); if (!$t) { ky_404($id ? '記録が見つかりません' : '面が見つかりません'); return; } $v = $w0 ?? array('state' => 'plan'); $err = ''; $sp = ky_spec('work'); $fid = (int)$t['id']; $once = ky_once();
    if (ky_post() && isset($_POST['del']) && $w0) { ky_delete_files('work', $id); ky_exec('DELETE FROM works WHERE id = ?', array($id)); ky_flash('消しました。'); ky_go(ky_u('face', array('id' => $fid))); return; }
    if (ky_post()) {
        if (!$w0 && ky_one('SELECT id FROM works WHERE once = ?', array($once))) { ky_flash('もう保存されています。'); ky_go(ky_u('face', array('id' => $fid))); return; }
        [$n, $err] = ky_read($sp, $_POST); if ($err === '') $err = ky_check_work($n); if ($err === '') $err = ky_clear_error($_FILES['photo'] ?? null);
        if ($err === '') { if ($w0) ky_update('works', $id, $n); else $id = ky_insert('works', $n + array('face_id' => $fid, 'once' => $once)); $fe = ky_save_files('work', $id, $_FILES['photo'] ?? array(), ky_post_s('cap', 120), isset($_POST['pub']) ? 1 : 0); ky_flash('保存しました。' . ($fe !== '' ? '【ファイル】' . $fe : '')); ky_go(ky_u('face', array('id' => $fid))); return; } $v = $n + $v;
    }
    ky_begin($w0 ? '直し・確かめを直す' : '直し・確かめを足す', 'works', '', $err); $lic = array(); foreach (ky_work_kinds() as $k => $x) if ($x[1] !== '') $lic[$k] = $x[1];
    echo '<p class="mut"><a href="' . h(ky_u('face', array('id' => $fid))) . '">' . h($t['sname'] . '　' . ky_fname($t)) . '</a></p><div class="card"><form method="post" enctype="multipart/form-data" data-once>' . ky_csrf() . '<input type="hidden" name="once" value="' . h($once) . '"><div class="note" id="lic" hidden></div>' . ky_fields($sp, $v) . '<h3 class="g" style="margin-top:14px">写真・書類（専門の会社の報告書の PDF など）</h3>' . ky_photo_inputs('説明（例：直したあと）', true) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>';
    if ($w0) echo '<h3>付いているファイル</h3>' . ky_files_block('work', $id) . '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')" style="margin-top:12px">' . ky_csrf() . '<button class="btn gray sm" name="del" value="1">この行を消す</button></form>';
    echo '</div>' . ky_shrink_js() . ky_once_js() . '<script>(function(){var L=' . json_encode($lic, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ',s=document.getElementById("f_kind"),b=document.getElementById("lic");function go(){b.hidden=!L[s.value];b.textContent=L[s.value]||""}s.addEventListener("change",go);go()})()</script>'; ky_foot();
}
/** 現場担当が、することの決まった確かめを済みにする（工事と、専門家に見てもらうものは事務が入れる）。 */
function ky_page_work_done(int $id): void
{
    $w = ky_get('works', $id); if (!$w || $w['state'] !== 'ok' || !in_array($w['kind'], array('oukyu', 'chikaku', 'keika', 'other'), true)) { ky_404('することが決まった確かめだけを、済みにできます', $w ? 409 : 404); return; } $t = ky_face((int)$w['face_id']); $err = ''; $d = ky_today(); $x = '';
    if (ky_post()) { $d = ky_date(ky_post_s('done_on')); $x = ky_post_s('result', 4000); $n = array('state' => 'done', 'done_on' => $d, 'result' => $x, 'vendor' => $w['vendor'] !== '' ? $w['vendor'] : ky_me()['name'], 'open_ok' => isset($_POST['open_ok']) ? 1 : (int)$w['open_ok']); $err = ky_check_work($n + $w); if ($err === '') $err = ky_clear_error($_FILES['photo'] ?? null); if ($err === '') { ky_update('works', $id, $n); $fe = ky_save_files('work', $id, $_FILES['photo'] ?? array(), ky_post_s('cap', 120), 1); ky_flash('済みにしました。' . ($fe !== '' ? '【写真】' . $fe : '')); ky_go(ky_u('face', array('id' => $t['id']))); return; } }
    ky_begin(ky_work_kinds()[$w['kind']][0] . ' を済みにする', 'works', '', $err); echo '<div class="card"><p><b>' . h($t['sname'] . '　' . ky_fname($t)) . '</b><br>' . nl2br(h($w['what'])) . '</p><form method="post" enctype="multipart/form-data" data-once>' . ky_csrf() . '<label class="f" for="done_on">終わった日</label><input type="text" id="done_on" name="done_on" value="' . h($d ?: ky_post_s('done_on')) . '" style="max-width:200px"><label class="f" for="result">したこと・分かったこと（報告に載ります）</label><textarea id="result" name="result">' . h($x) . '</textarea><label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「安全」「雨漏りしません」などの約束になる言葉を読み直した</span></label><h3>写真</h3>' . ky_photo_inputs('説明（例：近くで見たところ）', false, false) . '<p style="margin-top:14px"><button class="btn">済みにする</button></p></form></div>' . ky_shrink_js() . ky_once_js(); ky_foot();
}
function ky_due_rows(): array { $o = array(); $ord = array('over' => 0, 'near' => 1, 'unknown' => 2, 'ok' => 3); foreach (ky_faces(0, true) as $t) { $d = ky_due($t); $o[] = array($ord[$d['st']] ?? 9, $d['date'], $t, $d); } usort($o, fn($a, $b) => array($a[0], $a[1], $a[2]['sname']) <=> array($b[0], $b[1], $b[2]['sname'])); return $o; }
function ky_page_due(): void
{
    $r = ky_due_rows(); ky_begin('点検の期限', 'due', ky_a('CSV に書き出す', 'csv', array('t' => 'due'))); echo '<div class="card">' . ky_table(array('面', '建物', '期限', ''), array_map(fn($x) => array(ky_flink($x[2]), h($x[2]['sname']) . '<br><span class="mut">' . h($x[2]['cname']) . '</span>', ky_due_cell($x[3]), ky_a('点検を入れる', 'insp_edit', array('face' => $x[2]['id']))), array_slice($r, 0, 400)), '点検中の面はありません。', true) . (count($r) > 400 ? '<p class="mut">400 面までを出しています。全部は CSV で書き出せます。</p>' : '') . '</div>'; ky_foot();
}

/* ----- 飛行の記録 ----- */
function ky_flight_table(array $a, bool $who): string
{
    return ky_table(array_merge(array('日と時刻'), $who ? array('建物') : array(), array('操縦した人・機体', '飛ばし方と許可', 'そろっていないもの', '')), array_map(function ($f) use ($who) {
        $g = ky_flight_gaps($f); $sp = ky_multi_text($f['specials'], ky_specials()); $st = array('plan' => 'near', 'done' => 'ok', 'stop' => 'gray')[$f['state']];
        return array_merge(array('<b class="nw">' . h($f['flown_on']) . '</b><br><span class="mut nw">' . h($f['t_from'] . ($f['t_to'] !== '' ? '〜' . $f['t_to'] : '')) . '</span> ' . ky_tag($st, ky_flight_states()[$f['state']]) . ($f['event'] === 'yes' ? '<br>' . ky_tag('over', '事故・異常あり') : '')), $who ? array(h($f['sname'])) : array(), array(ky_u_na($f['pilot']) . '<br><span class="mut">' . h($f['model'] . ' ' . $f['reg_no']) . '</span>', ($sp !== '' ? h($sp) . '<br>' : '') . '<span class="mut">' . (h(ky_permits()[$f['permit']] ?? '') ?: '許可・承認は未確認') . ($f['permit_no'] !== '' ? '　' . h($f['permit_no']) : '') . '</span>', $g ? ky_tag($f['state'] === 'done' ? 'ng' : 'near', count($g) . ' つ') . '<br><span class="mut">' . h(implode('・', $g)) . '</span>' : '—', ky_can_edit($f) ? ky_a('開く', 'flight_edit', array('id' => $f['id'])) : '')); }, $a), '飛行の記録はまだありません。', true);
}
function ky_page_flights(): void
{
    $sid = ky_get_i('site'); ky_begin('飛行の記録', 'flights', ky_office() ? ky_a('CSV に書き出す', 'csv', array('t' => 'flights')) : ''); echo '<div class="note">この記録は、どの点検がどの飛行の写真かを残す控えです。航空法の飛行日誌は、機体ごとに別に備えて書きます。</div><div class="card">' . ky_flight_table(array_slice(ky_flights($sid), 0, 200), true) . '</div>' . ky_card('飛行の記録を足す', ky_table(array('建物', ''), array_map(fn($s) => array('<b>' . h($s['name']) . '</b>', ky_a('この建物で足す', 'flight_edit', array('site' => $s['id']))), ky_site_rows()), '建物はまだありません。', true)); ky_foot();
}
function ky_page_flight_edit(int $id): void
{
    $f0 = $id ? ky_get('flights', $id) : null; $s = $id && !$f0 ? null : ky_get('sites', $f0 ? (int)$f0['site_id'] : ky_get_i('site')); if (!$s) { ky_404($id ? '飛行の記録が見つかりません' : '建物が見つかりません'); return; } if ($f0 && !ky_can_edit($f0)) { ky_404('この記録は、事務の人だけが直せます（現場担当が直せるのは、自分が入れた ' . KY_FIELD_EDIT_DAYS . '日以内の記録です）', 403); return; }
    $sid = (int)$s['id']; $err = ''; $sp = ky_spec('flight'); $once = ky_once(); $last = $f0 ? null : ky_one("SELECT * FROM flights WHERE state = 'done' ORDER BY flown_on DESC, id DESC LIMIT 1"); $v = $f0 ?? array('flown_on' => ky_today(), 'state' => 'plan', 'specials' => '[]', 'pre' => '[]', 'pilot' => ky_me()['name'], 'told' => $s['around']) + array_intersect_key($last ?? array(), array_flip(array('model', 'reg_no', 'small'))) + ($last && $last['pilot'] === ky_me()['name'] ? array('lic_no' => $last['lic_no']) : array());
    if (ky_post() && isset($_POST['del']) && $f0) { if (!ky_office()) { ky_404('記録を消せるのは、事務の人だけです', 403); return; } if (ky_one('SELECT id FROM insps WHERE flight_id = ?', array($id))) $err = '点検の記録とつながっている飛行の記録は消せません。'; else { ky_exec('DELETE FROM flights WHERE id = ?', array($id)); ky_flash('飛行の記録を消しました。'); ky_go(ky_u('site', array('id' => $sid))); return; } }
    elseif (ky_post()) {
        if (!$f0 && ky_one('SELECT id FROM flights WHERE once = ?', array($once))) { ky_flash('もう保存されています。'); ky_go(ky_u('site', array('id' => $sid))); return; }
        [$n, $err] = ky_read($sp, $_POST); $n['specials'] = ky_read_multi($_POST['specials'] ?? null, ky_specials()); $n['pre'] = ky_read_multi($_POST['pre'] ?? null, ky_prechecks()); if ($err === '') $err = ky_check_flight($n); if ($err === '' && $f0 && ($n['flown_on'] !== $f0['flown_on'] || $n['state'] !== 'done') && ky_one('SELECT id FROM insps WHERE flight_id = ?', array($id))) $err = '点検の記録とつながっているので、日付と「飛ばした」は変えられません。先に点検の記録のほうを直してください。';
        if ($err === '') { if ($f0) ky_update('flights', $id, $n); else $id = ky_insert('flights', $n + array('site_id' => $sid, 'user_id' => (int)ky_me()['id'], 'once' => $once)); $g = ky_flight_gaps(ky_get('flights', $id)); ky_flash('飛行の記録を保存しました。' . ($g ? ($n['state'] === 'plan' ? '飛ばす前にそろえるもの：' : '記録に抜けているもの：') . implode('・', $g) : '')); ky_go($g ? ky_u('flight_edit', array('id' => $id)) : ky_u('site', array('id' => $sid))); return; } $v = $n + $v;
    }
    ky_begin($f0 ? '飛行の記録を直す' : '飛行の記録を足す', 'flights', '', $err); $g = $f0 ? ky_flight_gaps($f0) : array(); if ($g && $err === '') { echo '<div class="note"><b>' . ($f0['state'] === 'plan' ? '飛ばす前にそろえるもの' : '記録に抜けているもの') . '</b><br>' . h(implode('・', $g)) . '</div>'; } if (($v['event'] ?? '') === 'yes') echo '<div class="err">事故（人のけが・物の損壊・航空機との接触など）は、すぐに飛行をやめて人を助け、国土交通大臣に報告します。けが・制御できなくなった・飛行中の発火なども報告の対象です（航空法 第132条の90・第132条の91）。この画面に書いただけでは報告になりません。</div>';
    echo '<p class="mut"><a href="' . h(ky_u('site', array('id' => $sid))) . '">' . h($s['name']) . '</a></p><div class="card"><div class="note">この記録は、点検と写真につなげる控えです。航空法の飛行日誌の代わりにはなりません。</div><form method="post" data-once>' . ky_csrf() . '<input type="hidden" name="once" value="' . h($once) . '"><h3 class="g">当てはまる飛ばし方（1つでも当てはまれば特定飛行。建物の点検は「30m以内」に当たることが多い）</h3>' . ky_multi_boxes('specials', ky_specials(), (string)$v['specials']) . ky_fields($sp, $v) . '<h3 class="g" style="margin-top:12px">飛ばす前の確認</h3>' . ky_multi_boxes('pre', ky_prechecks(), (string)$v['pre']) . '<p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form>' . ($f0 && ky_office() ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')">' . ky_csrf() . '<button class="btn gray sm" name="del" value="1">この記録を消す</button></form>' : '') . '</div>' . ky_once_js(); ky_foot();
}

/* ----- 報告書 ----- */
function ky_page_report(): void
{
    $sid = ky_get_i('site'); $s = $sid ? (ky_site_rows('s.id = ' . $sid)[0] ?? null) : null; $err = '';
    if (!$s) { ky_begin('報告書', 'report'); echo '<div class="card"><p>建物を選びます。</p>' . ky_table(array('建物', '最後の点検', '最後に送った報告', ''), array_map(function ($x) { $m = ky_one("SELECT MAX(i.done_on) d FROM insps i JOIN faces t ON t.id = i.face_id WHERE t.site_id = ? AND i.status = ''", array((int)$x['id'])); $r = ky_one("SELECT MAX(sent_on) d FROM reports WHERE site_id = ?", array((int)$x['id'])); return array('<b>' . h($x['name']) . '</b><br><span class="mut">' . h($x['cname']) . '</span>', h((string)($m['d'] ?? '')) ?: '—', h((string)($r['d'] ?? '')) ?: '—', ky_a('報告書を作る', 'report', array('site' => $x['id']), 'btn sm')); }, ky_site_rows('1=1')), '建物はまだありません。', true) . '</div>'; ky_foot(); return; }
    [$f, $to] = ky_report_range($sid); $q = array('site' => $sid, 'from' => $f, 'to' => $to); $m = ky_report_data($sid, $f, $to); $r = $m['report']; $cm = (string)($r['comment'] ?? ''); $df = (string)($r['draft'] ?? ''); $sent = (string)($r['sent_on'] ?? '');
    if (ky_post()) {
        $t = ky_post_s('comment', 4000);
        if (isset($_POST['drop'])) { ky_report_save($sid, $f, $to, array('draft' => '', 'draft_by' => '')); ky_flash('下書きを捨てました。'); }
        elseif (isset($_POST['sent'])) { $x = ky_post_s('sent_on'); $d = ky_date($x); if ($x !== '' && ($d === '' || $d > ky_today() || $d < $f)) $err = '送った日「' . mb_substr($x, 0, 30) . '」は、報告の期間の始まりから今日までの日付で入れてください。'; else { ky_report_save($sid, $f, $to, array('sent_on' => $d)); ky_flash('送った日を保存しました。'); } }
        else { $err = ky_guard(array('まとめ' => $t), isset($_POST['open_ok'])); if ($err === '') { ky_report_save($sid, $f, $to, array('comment' => $t) + (isset($_POST['adopt']) ? array('draft' => '', 'draft_by' => '') : array())); ky_flash(isset($_POST['adopt']) ? '下書きを確かめて、報告書のまとめにしました。' : 'まとめを保存しました。'); } elseif (isset($_POST['adopt'])) $df = $t; else $cm = $t; }
        if ($err === '') { ky_go(ky_u('report', $q)); return; }
    }
    ky_begin('報告書　' . $s['name'], 'report', ky_a('報告書を印刷する', 'print', array('f' => 'report') + $q, 'btn sm') . ky_a('写真一式（ZIP）', 'zip', $q), $err); $ok = '<label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「安全」「雨漏りしません」などの約束になる言葉を読み直した</span></label>';
    echo '<form class="bar noprint"><input type="hidden" name="p" value="report"><input type="hidden" name="site" value="' . $sid . '"><label class="mut">期間 <input type="text" name="from" value="' . h($f) . '" style="width:140px" aria-label="期間の始まり"></label><span>〜</span><input type="text" name="to" value="' . h($to) . '" style="width:140px" aria-label="期間の終わり"><button class="btn sm">見る</button></form>';
    $j = array(); foreach ($m['judge'] as $k => $n) if ($n) $j[] = ky_judge_tag($k) . ' ' . $n . ' 面'; $nt = count(array_filter($m['faces'], fn($x) => !$x['v'] && $x['t']['state'] === 'live')); echo ky_card('この期間の中身', '<p>点検した面 <b>' . $m['seen'] . ' 面</b>' . ($nt ? '　' . ky_tag('unknown', 'この期間に点検していない面 ' . $nt) : '') . '</p><p>' . (implode('　', $j) ?: 'この期間の点検の記録はありません。') . '</p><p>' . h(ky_shots_text($m)) . '</p>' . ($m['blank'] ? '<p class="mut">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります（報告書にもそう出ます）。</p>' : ''));
    if ($df !== '') echo ky_card('AI の下書き', '<div class="note">' . h($r['draft_by'] ?? '') . ' の下書きです。確かめて直し、押すまで報告書に入りません。</div><form method="post">' . ky_csrf() . '<textarea name="comment" aria-label="AI の下書き" style="min-height:120px">' . h($df) . '</textarea>' . $ok . '<p class="bar" style="margin-top:8px"><button class="btn sm" name="adopt" value="1">確かめて報告書に入れる</button><button class="btn gray sm" name="drop" value="1">捨てる</button></p></form>');
    echo ky_card('まとめと送った日', '<form method="post">' . ky_csrf() . '<label class="f" for="cm">依頼主へのまとめ（報告書のはじめに載ります）</label><textarea id="cm" name="comment" style="min-height:110px">' . h($cm) . '</textarea>' . $ok . '<p style="margin-top:8px"><button class="btn sm">保存する</button></p></form><form method="post" class="bar">' . ky_csrf() . '<label class="mut">送った日 <input type="text" name="sent_on" value="' . h($sent) . '" placeholder="' . h(ky_today()) . '" style="width:140px"></label><button class="btn gray sm" name="sent" value="1">送った日を保存</button></form>');
    echo ky_card('面ごとの中身', ky_table(array('面', '判定', '見えたこと', '傷みの場所'), array_map(fn($x) => array(ky_flink($x['t']), $x['v'] ? ky_judge_tag($x['v']['judge']) : ($x['t']['state'] === 'live' ? ky_tag('unknown', '点検していない') : ky_tag('gray', ky_states()[$x['t']['state']])), $x['v'] ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', count($x['marks']) . ' か所'), $m['faces']), '面はまだありません。', true)); ky_foot();
}
/** 撮った枚数と渡す枚数。都合のよい写真だけを出していないかが、依頼主に分かるようにする。 */
function ky_shots_text(array $m): string { return '撮った写真 ' . ($m['shots_un'] ? ($m['shots'] ? $m['shots'] . ' 枚と、' : '') . '枚数が未記入の点検 ' . $m['shots_un'] . ' 件' : $m['shots'] . ' 枚') . '。この台帳から渡す写真 ' . $m['pub'] . ' 枚、写り込みなどの理由で渡していない写真 ' . $m['held'] . ' 枚。'; }
function ky_page_zip(): void
{
    $s = ky_get('sites', ky_get_i('site')); $a = ky_date(ky_get_s('from')); $b = ky_date(ky_get_s('to')); if (!$s || $a === '' || $b === '' || $a > $b) { ky_404('建物か期間が見つかりません'); return; } $f = ky_photo_zip((int)$s['id'], $a, $b);
    header('Content-Type: application/zip'); header('Cache-Control: private, no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Length: ' . filesize($f)); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('写真一式_' . $s['name'] . '_' . $a . '_' . $b . '.zip')); readfile($f); @unlink($f);
}

/* ----- 決まり・設定 ----- */
function ky_page_rules(): void
{
    ky_begin('決まりと出どころ', 'x'); echo '<div class="card"><div class="note">' . h(ky_disclaimer()) . '</div>' . ky_table(array('決まり', '中身', '出どころ'), array_map(fn($r) => array('<b>' . h($r[0]) . '</b>', h($r[1]), '<span class="mut">' . h($r[2]) . '</span>'), ky_rule_rows()), '') . '</div>' . ky_card('この台帳では決められないこと（確かめる先）', ky_table(array('確かめること', '確かめる先'), array_map(fn($r) => array(h($r[0]), h($r[1])), ky_ask_rows()), ''));
    echo ky_card('点検の項目と、もとにしたところ', ky_table(array('項目', '選ぶ所見', '出す面', 'もとにしたところ'), array_map(fn($x) => array(h($x['t']), h(implode('／', $x['c'])), h(implode('・', array_map(fn($g) => array('roof' => '屋根', 'flat' => '屋上', 'wall' => '外壁', 'bal' => 'ベランダ')[$g], $x['f']))), h($x['b'])), array_values(ky_items())), ''));
    $l = ''; foreach (ky_laws() as $x) $l .= '<li><a href="https://laws.e-gov.go.jp/law/' . h($x['id']) . '" rel="noopener">' . h($x['name']) . '</a>（' . h($x['num']) . '）<br><span class="mut">' . h($x['ver']) . '</span></li>'; $s = ''; foreach (ky_sources() as $x) $s .= '<li><a href="' . h($x[1]) . '" rel="noopener">' . h($x[0]) . '</a></li>'; echo ky_card('確かめた法令の版（' . KY_CHECKED_ON . '）', '<ul>' . $l . '</ul>') . ky_card('公表物', '<ul>' . $s . '</ul>'); ky_foot();
}
function ky_page_settings(): void
{
    $err = ''; if (ky_post()) { $n = array(); foreach (ky_soon_spec() as $k => [$d, $lo, $hi, $l]) { $x = ky_int(ky_post_s($k)); if ($x === null || $x < $lo || $x > $hi) { $err = $l . 'は ' . $lo . '〜' . $hi . ' の整数で入れてください。'; break; } $n[$k] = $x; } if ($err === '') { foreach ($n as $k => $x) ky_set('soon_' . $k, (string)$x); ky_flash('保存しました。'); ky_go(ky_u('settings')); return; } }
    ky_begin('設定', 'x', '', $err); echo '<div class="card"><p class="mut">会社で決める値です（法令の値ではありません）。</p><form method="post">' . ky_csrf(); foreach (ky_soon_spec() as $k => [$d, $lo, $hi, $l]) echo '<label class="f" for="s_' . $k . '">' . h($l) . '（' . $lo . '〜' . $hi . '）</label><input type="text" id="s_' . $k . '" name="' . $k . '" value="' . h(ky_post() ? ky_post_s($k) : (string)ky_soon($k)) . '" inputmode="numeric" style="max-width:140px">';
    echo '<p style="margin-top:14px"><button class="btn">保存する</button></p></form></div>' . ky_card('会社の名前など', '<p>サーバーの kyane_config.php で決めます：KY_ORG_NAME（会社の名前）・KY_ORG_TEL（電話）・KY_ORG_NOTE（報告書に出す許可や資格）・KY_API_TOKEN（AI の窓口）・KY_FILE_MAX_MB・KY_DATA_DIR・KY_BRAND_COLOR。使う人は「使う人」で足します。</p>'); $b = ''; foreach (ky_csv_names() as $t => $l) if ($t !== 'template') $b .= ky_a($l, 'csv', array('t' => $t)); echo ky_card('CSV', '<p class="mut">社内のメモと現場への連絡は、どの CSV にも出しません。</p><p class="bar">' . $b . ky_a('建物と面を CSV で入れる', 'import') . '</p>'); ky_foot();
}

function ky_csv_out(string $name) { header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv')); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o; }
/** 表計算で式として動く頭の文字（前に空白や改行があっても、全角でも）には ' を付ける。数だけの値はそのまま。 */
function ky_csv_cell($x): string { $x = (string)$x; return preg_match('/^[\s\x{3000}\x00-\x1F]*[=+\-@＝＋－＠|%]/u', $x) && !preg_match('/^-?\d+(\.\d+)?$/D', $x) || preg_match('/^[\t\r\n]/', $x) ? "'" . $x : $x; }
function ky_put($o, array $row): void { fputcsv($o, array_map('ky_csv_cell', $row), ',', '"', ''); }
function ky_csv_names(): array { return array('faces' => '建物と面の台帳', 'insps' => '点検の記録', 'marks' => '傷みの場所', 'works' => '直しと確かめ', 'flights' => '飛行の記録', 'due' => '点検の期限', 'clients' => '依頼主', 'template' => '建物と面の取り込みの見本'); }
function ky_import_cols(): array { return array('cname' => '依頼主', 'sname' => '建物', 'no' => '面の番号', 'kind' => '種類', 'dir' => '向き', 'place' => '場所の目印', 'material' => '材料', 'area' => '広さm2', 'painted' => '前の塗り替え', 'every' => '点検の間隔'); }
function ky_page_csv(): void { $t = ky_get_s('t'); if (!isset(ky_csv_names()[$t])) { ky_404(); return; } $o = ky_csv_out(ky_csv_names()[$t]); ky_csv_rows($t, function (array $r) use ($o) { ky_put($o, $r); }); fclose($o); }
/** CSV の中身。社内のメモ・現場への連絡は読まない。 */
function ky_csv_rows(string $t, callable $put): void
{
    $every = fn($k) => ky_every()[$k][0] ?? ''; $nx = fn($a, $k) => $a[$k] ?? '未確認'; $fk = fn($k) => ky_face_kinds()[$k][0] ?? '';
    if ($t === 'template') { $put(array_values(ky_import_cols())); $put(array('見本工務店', '見本台の家', 'R1', '屋根', '南', '2階の屋根', 'スレート', '48', '2016年ごろ塗装', '1年に1回')); }
    elseif ($t === 'clients') { $put(array('依頼主', 'ふりがな', '種類', '窓口', '電話番号', 'メール', '住所', '依頼のきっかけ', '契約の始まり', '契約の終わり', '面の数')); foreach (ky_all('SELECT * FROM clients ORDER BY kana, name') as $c) $put(array($c['name'], $c['kana'], $nx(ky_client_kinds(), $c['kind']), $c['person'], $c['tel'], $c['email'], $c['address'], $nx(ky_origins(), $c['origin']), $c['contract_from'], $c['contract_to'], ky_count("SELECT COUNT(*) FROM faces t JOIN sites s ON s.id = t.site_id WHERE s.client_id = ? AND t.state = 'live'", array((int)$c['id'])))); }
    elseif ($t === 'faces') { $put(array_merge(array_values(ky_import_cols()), array('下にあるもの', '面の状態', '無くなった日', '最後の点検', '最後の判定', '見ている傷みの場所', '次の期限'))); foreach (ky_faces() as $x) { $v = ky_last_insp((int)$x['id']); $put(array($x['cname'], $x['sname'], $x['no'], $fk($x['kind']), ky_dirs()[$x['dir']] ?? '', $x['place'], $x['material'], $x['area'], $x['painted'], $every($x['every']), ky_multi_text($x['below'], ky_below()), ky_states()[$x['state']], $x['removed_on'], $v['done_on'] ?? '', $v ? ky_judges()[$v['judge']][0] : 'まだ点検していない', ky_count("SELECT COUNT(*) FROM marks WHERE face_id = ? AND state = 'open'", array((int)$x['id'])), ky_due_text(ky_due($x)))); } }
    elseif ($t === 'insps') { $it = ky_items(); $put(array_merge(array('建物', '面の番号', '種類', '向き', '点検した日', '点検の種類', '点検した人', '見た方法', '撮った枚数', '結果'), array_column($it, 't'), array('ようす', '判定', '判定の理由', '次に見る日', '説明', '状態')));
        foreach (ky_all('SELECT * FROM insps ORDER BY done_on, id') as $v) { $x = ky_face((int)$v['face_id']); $use = ky_items_of($x['kind']); $ck = ky_json($v['checks']); $nt = ky_json($v['notes']); $m = array(); $n = array(); foreach ($it as $k => $i) { $z = (string)($ck[$k] ?? ''); $m[] = !isset($use[$k]) ? '（この面では見ない）' : ($i['c'][$z] ?? array('none' => 'なし', 'na' => '見られない')[$z] ?? '未確認'); if (isset($nt[$k])) $n[] = $i['t'] . '：' . $nt[$k]; } $put(array_merge(array($x['sname'], $x['no'], $fk($x['kind']), ky_dirs()[$x['dir']] ?? '', $v['done_on'], ky_insp_kinds()[$v['kind']] ?? '', $v['person'], ky_multi_text($v['how'], ky_hows()), $v['shots'], ky_result($v, $x['kind'])['text']), $m, array(implode('／', $n), ky_judges()[$v['judge']][0] ?? '', $v['why'], $v['next_on'], $v['findings'], $v['status'] === 'draft' ? 'AI の下書き' : ''))); } }
    elseif ($t === 'marks') { $put(array('建物', '面の番号', '場所の番号', '傷みの種類', '場所の目印', '見た日', '程度', '見比べ', '大きさ・数', '見えたこと', '写真の数', 'いま')); foreach (ky_all('SELECT o.*, i.done_on, m.no mno, m.kind mkind, m.part, m.state mstate, m.face_id FROM obs o JOIN marks m ON m.id = o.mark_id JOIN insps i ON i.id = o.insp_id ORDER BY m.face_id, CAST(m.no AS INTEGER), i.done_on, i.id') as $o) { $x = ky_face((int)$o['face_id']); $put(array($x['sname'], $x['no'], $o['mno'], ky_mark_kinds()[$o['mkind']] ?? '', $o['part'], $o['done_on'], ky_levels()[$o['level']][0] ?? '', ky_changes()[$o['change']][0] ?? '', $o['size'], $o['note'], count(ky_files('obs', (int)$o['id'])), $o['mstate'] === 'fixed' ? '直した' : '見ている')); } }
    elseif ($t === 'works') { $put(array('建物', '面の番号', '面の種類', '種類', 'すること', '進み具合', '依頼主に伝えた日', '依頼主の返事', '工事をする会社', '契約・資格の確かめ', '予定の日', '終わった日', 'した人・頼んだ先', 'したこと・分かったこと', '直したあとを見る日')); foreach (ky_works(0, 0, false) as $w) $put(array($w['sname'], $w['no'], $fk($w['fkind']), ky_work_kinds()[$w['kind']][0] ?? '', $w['what'], ky_work_states()[$w['state']] ?? '', $w['told_on'], $w['reply'], ky_contracts()[$w['contract']] ?? '', $w['lic'], $w['plan_on'], $w['done_on'], $w['vendor'], $w['result'], $w['after_on'])); }
    elseif ($t === 'flights') { $put(array('建物', '日', '離陸', '着陸', 'いま', '操縦した人', '技能証明書の番号', '機体', '登録記号', '離着陸の場所と経路', '飛ばし方', '許可・承認', '許可・承認の番号', '許可の終わりの日', '飛行計画の通報', '下に人を入れない措置', '近所への知らせ', '天気', '風m/秒', '飛ばす前の確認', '飛行日誌', '事故・異常', 'その中身', 'そろっていないもの')); foreach (ky_flights() as $f) $put(array($f['sname'], $f['flown_on'], $f['t_from'], $f['t_to'], ky_flight_states()[$f['state']], $f['pilot'], $f['lic_no'], $f['model'], $f['reg_no'], $f['place'], ky_multi_text($f['specials'], ky_specials()), $nx(ky_permits(), $f['permit']), $f['permit_no'], $f['permit_to'], $f['plan_no'], $f['control'], $f['told'], $f['weather'], $f['wind'], ky_multi_text($f['pre'], ky_prechecks()), (int)$f['logbook'] ? '書いた' : 'まだ', array('no' => 'なかった', 'yes' => 'あった')[$f['event']] ?? '未確認', $f['event_note'], implode('・', ky_flight_gaps($f)))); }
    elseif ($t === 'due') { $put(array('依頼主', '建物', '面の番号', '種類', '向き', '期限', '残りの日数', '状態', '理由')); foreach (ky_due_rows() as $r) { $d = $r[3]; $put(array($r[2]['cname'], $r[2]['sname'], $r[2]['no'], $fk($r[2]['kind']), ky_dirs()[$r[2]['dir']] ?? '', $d['date'], $d['date'] !== '' ? ky_days(ky_today(), $d['date']) : '', array('over' => '過ぎた', 'near' => '近い', 'ok' => 'まだ先', 'unknown' => '未確認')[$d['st']] ?? '', $d['why'])); } }
}
/** 建物と面の CSV を読む。1行でも読めなければ何も入れない。戻り値 [足した数, 直した数, エラーの配列, 読まなかった見出し]。空の欄は、前の値を消さない。 */
function ky_import(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) $csv = substr($csv, 3); if (!mb_check_encoding($csv, 'UTF-8')) { if (!mb_check_encoding($csv, 'SJIS-win')) return array(0, 0, array('文字コードを読めません。UTF-8 か Shift_JIS で保存してください。'), array()); $csv = mb_convert_encoding($csv, 'UTF-8', 'SJIS-win'); }
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f); $cols = ky_import_cols(); $head = array_map(fn($x) => trim((string)$x), fgetcsv($f, 0, ',', '"', '') ?: array()); $at = array(); foreach ($cols as $k => $l) { $i = array_search($l, $head, true); if ($i !== false) $at[$k] = $i; } $skip = array_values(array_filter(array_diff($head, $cols), 'strlen'));
    foreach (array('cname', 'sname', 'no') as $k) if (!isset($at[$k])) return array(0, 0, array('見出しの行に「' . $cols[$k] . '」がありません。'), $skip);
    $names = array('kind' => array_map(fn($e) => $e[0], ky_face_kinds()), 'dir' => ky_dirs(), 'every' => array_map(fn($e) => $e[0], ky_every())); $err = array(); $add = 0; $upd = 0; $line = 1; $seen = array(); $db = ky_db(); $db->beginTransaction();
    while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
        $line++; if (count($r) === 1 && trim((string)$r[0]) === '') continue; if ($line > 5001) { $err[] = '1度に入れられるのは 5,000 行までです。'; break; }
        $v = array(); foreach ($at as $k => $i) { $x = trim((string)($r[$i] ?? '')); $v[$k] = mb_substr(preg_match("/^'[\s\x{3000}]*[=+\-@＝＋－＠|%]/u", $x) ? substr($x, 1) : $x, 0, 300); } $e = '';
        foreach (array('cname', 'sname', 'no') as $k) if ($v[$k] === '' && !$e) $e = '「' . $cols[$k] . '」が空です';
        foreach ($names as $k => $o) if (!$e && ($v[$k] ?? '') !== '') { $x = array_search($v[$k], $o, true); if ($x === false) $e = $cols[$k] . '「' . $v[$k] . '」は、' . implode('・', $o) . ' のどれかにしてください'; else $v[$k] = $x; }
        if (!$e && ($v['area'] ?? '') !== '') { $x = ky_num($v['area'], 50000); if ($x === null) $e = '広さm2「' . $v['area'] . '」は、50000 までの数で入れてください'; else $v['area'] = $x; }
        $key = $v['cname'] . "\0" . $v['sname'] . "\0" . $v['no']; if (!$e && isset($seen[$key])) $e = $seen[$key] . ' 行目と同じ建物・番号です'; $seen[$key] = $line;
        if (!$e) {
            $c = ky_all('SELECT id FROM clients WHERE name = ?', array($v['cname'])); $n = array_filter(array_diff_key($v, array('cname' => 1, 'sname' => 1, 'no' => 1)), fn($x) => $x !== '');
            if (count($c) > 1) $e = '同じ名前の依頼主が2つあります。画面から入れてください';
            else {
                $cid = $c ? (int)$c[0]['id'] : ky_insert('clients', array('name' => $v['cname'])); $s = ky_one('SELECT id FROM sites WHERE client_id = ? AND name = ?', array($cid, $v['sname'])); $sid = $s ? (int)$s['id'] : ky_insert('sites', array('client_id' => $cid, 'name' => $v['sname'], 'state' => 'use')); $t = ky_one('SELECT * FROM faces WHERE site_id = ? AND no = ?', array($sid, $v['no']));
                if ($t) { if (isset($n['kind']) && $n['kind'] !== $t['kind'] && ky_one('SELECT id FROM insps WHERE face_id = ?', array((int)$t['id']))) $e = '点検の記録がある面は、種類を変えられません'; elseif ($n) ky_update('faces', (int)$t['id'], $n); $upd++; }
                elseif (!isset($n['kind'])) $e = '新しい面には「種類」が要ります'; else { ky_insert('faces', $n + array('site_id' => $sid, 'no' => $v['no'], 'state' => 'live')); $add++; }
            }
        }
        if ($e) { $err[] = $line . ' 行目：' . $e; if (count($err) >= 20) break; }
    }
    if ($line === 1) $err[] = '中身の行がありません。'; if ($err) { $db->rollBack(); return array(0, 0, $err, $skip); } $db->commit(); return array($add, $upd, array(), $skip);
}
function ky_page_import(): void
{
    $err = '';
    if (ky_post()) { $f = $_FILES['csv'] ?? array(); if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) $err = 'CSV ファイル（5MB まで）を選んでください。'; else { [$a, $u, $e, $sk] = ky_import((string)file_get_contents($f['tmp_name'])); if ($e) $err = "読めない行があるので、何も入れていません。\n" . implode("\n", $e); else { ky_flash('面を ' . $a . ' 足し、' . $u . ' 直しました。' . ($sk ? '読まなかった列：' . mb_strimwidth(implode('・', $sk), 0, 120, '…') . '。' : '')); ky_go(ky_u('sites')); return; } } }
    ky_begin('建物と面を CSV で入れる', 'sites', '', $err); echo '<div class="card"><p>見出しの行は、見本のとおりにしてください。依頼主と建物が無ければ作ります。同じ建物・同じ番号の面があれば、入っている欄だけを直します（空の欄は前の値を残します）。1行でも読めなければ、何も入れません。UTF-8 と Shift_JIS を読めます。</p><p>' . ky_a('見本の CSV', 'csv', array('t' => 'template')) . '</p><form method="post" enctype="multipart/form-data">' . ky_csrf() . '<input type="file" name="csv" accept=".csv,text/csv" aria-label="CSV"><p style="margin-top:12px"><button class="btn">読み込む</button></p></form></div>'; ky_foot();
}

/* ----- ファイル ----- */
function ky_page_file(int $id): void
{
    $f = ky_get('files', $id); $path = $f ? ky_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || !is_file($path)) { ky_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . (in_array($f['mime'], array('image/jpeg', 'application/pdf'), true) ? $f['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['mime'] === 'application/pdf' ? 'document_' . $id . '.pdf' : 'photo_' . $id . '.jpg')); readfile($path);
}
/** ファイルが付いている記録の画面。 */
function ky_owner_url(string $o, int $id): string { if ($o === 'obs') { $x = ky_get('obs', $id); return $x ? ky_u('marks', array('id' => $x['insp_id'], 'm' => $x['mark_id'])) : ky_u(); } return ky_u(array('site' => 'map', 'face' => 'face', 'insp' => 'insp_edit', 'work' => 'work_edit')[$o] ?? '', array('id' => $id)); }
function ky_page_file_edit(int $id): void
{
    $f = ky_get('files', $id); if (!$f || !ky_post()) { ky_404(); return; }
    if (isset($_POST['del'])) { @unlink(ky_dir() . '/files/' . basename((string)$f['path'])); ky_exec('DELETE FROM files WHERE id = ?', array($id)); } else ky_update('files', $id, array('pub' => ($_POST['pub'] ?? '') === '1' ? 1 : 0)); ky_go(ky_owner_url($f['owner'], (int)$f['owner_id']));
}
function ky_page_file_add(int $id): void
{
    $o = ky_get_s('o'); if (!ky_post() || !in_array($o, array('site', 'face'), true) || !ky_get($o === 'site' ? 'sites' : 'faces', $id)) { ky_404(); return; } $e = ky_clear_error($_FILES['photo'] ?? null); if ($e === '') $e = ky_save_files($o, $id, $_FILES['photo'] ?? array(), ky_post_s('cap', 120), 1); ky_flash($e !== '' ? $e : 'ファイルを置きました。'); ky_go(ky_owner_url($o, $id));
}
function ky_upload_form(string $o, int $id, string $ph): string { return '<form method="post" enctype="multipart/form-data" action="' . h(ky_u('file_add', array('o' => $o, 'id' => $id))) . '">' . ky_csrf() . ky_photo_inputs($ph, $o === 'site', false) . '<p style="margin-top:8px"><button class="btn sm">ファイルを足す</button></p></form>' . ky_shrink_js(); }
/** 写り込みを隠す。写真の上で四角に囲み、押すと元の写真に上書きする。 */
function ky_page_mask(int $id): void
{
    $f = ky_get('files', $id); if (!$f || $f['mime'] !== 'image/jpeg') { ky_404('写真が見つかりません'); return; } $err = '';
    if (ky_post()) { $r = json_decode(ky_post_s('rects', 6000), true); $err = ky_mask_photo($id, is_array($r) ? $r : array()); if ($err === '') { ky_flash('写り込みを隠しました。元の写真は残していません。'); ky_go(ky_office() || !in_array($f['owner'], array('site', 'work'), true) ? ky_owner_url($f['owner'], (int)$f['owner_id']) : ky_u()); return; } }
    $own = ky_office() || !in_array($f['owner'], array('site', 'work'), true) ? ky_owner_url($f['owner'], (int)$f['owner_id']) : ky_u(); ky_begin('写り込みを隠す', 'x', '<a class="btn ghost sm" href="' . h($own) . '">戻る</a>', $err); $u = h(ky_u('file', array('id' => $id, 'v' => substr((string)$f['updated_at'], -8))));
    echo '<div class="card"><p>近所の家の窓・洗濯物・人の顔・車の番号・表札などを、写真の上で四角に囲んでください（いくつでも）。囲んだ所を大きな色のます目で塗りつぶし、<b>元の写真に上書きします。元には戻せません。</b></p><div id="mk" style="position:relative;touch-action:none;user-select:none;line-height:0;max-width:900px"><img src="' . $u . '" alt="隠す写真" draggable="false" style="width:100%;display:block"></div><form method="post" class="bar" style="margin-top:12px">' . ky_csrf() . '<input type="hidden" name="rects" id="rects" value="[]"><button class="btn" id="go" disabled>囲んだ所を隠す</button><button class="btn gray" type="button" id="undo">1つ戻す</button><span class="mut" id="cnt">0 か所</span></form></div><style>#mk i{position:absolute;border:2px solid #c03b3b;background:rgba(192,59,59,.35);pointer-events:none}</style>';
    echo '<script>(function(){var k=document.getElementById("mk"),R=[],E=[],s=null,b=null;function p(e){var r=k.getBoundingClientRect();return[Math.max(0,Math.min(100,(e.clientX-r.left)/r.width*100)),Math.max(0,Math.min(100,(e.clientY-r.top)/r.height*100))]}function box(a,c){return[Math.min(a[0],c[0]),Math.min(a[1],c[1]),Math.abs(a[0]-c[0]),Math.abs(a[1]-c[1])]}function put(d,q){d.style.left=q[0]+"%";d.style.top=q[1]+"%";d.style.width=q[2]+"%";d.style.height=q[3]+"%"}function sync(){document.getElementById("rects").value=JSON.stringify(R.map(function(q){return q.map(function(n){return Math.round(n*100)/100})}));document.getElementById("cnt").textContent=R.length+" か所";document.getElementById("go").disabled=!R.length}k.addEventListener("pointerdown",function(e){s=p(e);b=document.createElement("i");k.appendChild(b);k.setPointerCapture(e.pointerId)});k.addEventListener("pointermove",function(e){if(s)put(b,box(s,p(e)))});k.addEventListener("pointerup",function(e){if(!s)return;var q=box(s,p(e));s=null;if(q[2]<0.5||q[3]<0.5){b.remove();return}R.push(q);E.push(b);sync()});document.getElementById("undo").onclick=function(){R.pop();var d=E.pop();if(d)d.remove();sync()}})()</script>'; ky_foot();
}

/* ================= AI（MCP）の窓口 ================= */
// 読むだけ＋下書きだけ。連絡先・住所・操縦者の名前と番号・社内のメモ・現場への連絡・写真・使う人の一覧は、ここから出さない。
function ky_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }; $tok = (string)KY_API_TOKEN;
    if ($tok === '' || KY_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KY_API_TOKEN が空）')); return; }
    if (!ky_post()) { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    if (!ky_gate('mcp_fail.json')) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    if (!hash_equals($tok, (string)($_SERVER['HTTP_X_KYANE_TOKEN'] ?? ''))) { usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    ky_gate('mcp_fail.json', '', true); $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = ky_mcp_cmd(is_string($in['cmd'] ?? null) ? $in['cmd'] : '', is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; } $out(200, array('ok' => true, 'result' => $res));
}
function ky_mcp_face(array $t): array
{
    $d = ky_due($t); $v = ky_last_insp((int)$t['id']); return array('id' => (int)$t['id'], 'site_id' => (int)$t['site_id'], 'site' => $t['sname'], 'no' => $t['no'], 'kind' => ky_face_kinds()[$t['kind']][0] ?? null, 'direction' => ky_dirs()[$t['dir']] ?? '未確認', 'place' => $t['place'], 'material' => $t['material'] ?: null, 'area_m2' => $t['area'] ?: null, 'last_painted' => $t['painted'] ?: null, 'below' => ky_multi_text($t['below'], ky_below()) ?: null, 'state' => ky_states()[$t['state']], 'last_judgement' => $v ? ky_judges()[$v['judge']][0] : null, 'last_inspected_on' => $v['done_on'] ?? null, 'due' => array('text' => ky_due_text($d), 'state' => $d['st'], 'date' => $d['date'] ?: null, 'why' => $d['why']));
}
function ky_mcp_insp(array $v, string $kind): array
{
    $ck = ky_json($v['checks']); $nt = ky_json($v['notes']); $c = array(); foreach (ky_items_of($kind) as $k => $x) { $m = (string)($ck[$k] ?? ''); $c[$x['t']] = array_filter(array('finding' => $x['c'][$m] ?? array('none' => 'なし', 'na' => '見られない')[$m] ?? '未確認', 'note' => $nt[$k] ?? ''), 'strlen'); }
    return array('id' => (int)$v['id'], 'face_id' => (int)$v['face_id'], 'done_on' => $v['done_on'], 'kind' => ky_insp_kinds()[$v['kind']] ?? null, 'person' => $v['person'], 'how' => ky_multi_text($v['how'], ky_hows()), 'shots_taken' => $v['shots'] !== '' ? (int)$v['shots'] : null, 'result' => ky_result($v, $kind)['text'], 'checks' => $c, 'judgement' => ky_judges()[$v['judge']][0] ?? null, 'reason' => $v['why'], 'next_on' => $v['next_on'] ?: null, 'findings' => $v['findings'], 'is_ai_draft' => $v['status'] === 'draft');
}
function ky_mcp_obs(array $o): array { return array('seen_on' => $o['done_on'], 'level' => ky_levels()[$o['level']][0] ?? null, 'change' => ky_changes()[$o['change']][0] ?? null, 'size' => $o['size'], 'note' => $o['note'], 'photos' => count(ky_files('obs', (int)$o['id']))); }
function ky_mcp_mark(array $m): array { return array('id' => (int)$m['id'], 'no' => $m['no'], 'kind' => ky_mark_kinds()[$m['kind']] ?? null, 'part' => $m['part'], 'state' => $m['state'] === 'fixed' ? '直した' : '見ている', 'history' => array_map('ky_mcp_obs', ky_obs_list((int)$m['id']))); }
function ky_mcp_work(array $w): array { return array('id' => (int)$w['id'], 'face_id' => (int)$w['face_id'], 'face' => ky_wfname($w), 'site' => $w['sname'], 'kind' => ky_work_kinds()[$w['kind']][0] ?? null, 'state' => ky_work_states()[$w['state']] ?? null, 'what' => $w['what'], 'told_on' => $w['told_on'] ?: null, 'reply' => $w['reply'], 'who_repairs' => ky_contracts()[$w['contract']] ?? null, 'planned_on' => $w['plan_on'] ?: null, 'done_on' => $w['done_on'] ?: null, 'result' => $w['result'], 'look_again_on' => $w['after_on'] ?: null); }
function ky_mcp_flight(array $f): array { return array('id' => (int)$f['id'], 'site' => $f['sname'], 'date' => $f['flown_on'], 'from' => $f['t_from'] ?: null, 'to' => $f['t_to'] ?: null, 'state' => ky_flight_states()[$f['state']], 'special' => ky_multi_text($f['specials'], ky_specials()) ?: null, 'permit' => ky_permits()[$f['permit']] ?? '未確認', 'event' => array('no' => 'なかった', 'yes' => 'あった')[$f['event']] ?? '未確認', 'missing' => ky_flight_gaps($f), 'linked_inspections' => (int)$f['used']); }
/** MCP の命令（試験から直接呼べるように分けてある）。 */
function ky_mcp_cmd(string $cmd, array $a): array
{
    $note = ky_disclaimer() . '安全・雨漏りしないとは書かないこと。工事をせかす言葉、火災保険の請求を勧める言葉は書かないこと。'; $int = fn(string $k) => is_numeric($a[$k] ?? null) ? (int)$a[$k] : 0; $str = fn(string $k, int $n = 300) => is_scalar($a[$k] ?? null) ? mb_substr(trim(mb_scrub((string)$a[$k], 'UTF-8')), 0, $n) : ''; $bad = fn(string $e, int $c = 400) => array('_error' => $e, '_code' => $c);
    if ($cmd === 'summary') { $n = array('n' => 0, 'over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); $ss = ky_site_rows(); foreach ($ss as $s) foreach (ky_site_stat((int)$s['id']) as $k => $x) $n[$k] += $x; $w = ky_works(); return array('today' => ky_today(), 'org' => KY_ORG_NAME, 'buildings' => count($ss), 'faces' => $n['n'], 'overdue' => $n['over'], 'soon' => $n['near'], 'unknown' => $n['unknown'], 'open_works' => count($w), 'urgent_or_expert' => count(array_filter($w, fn($x) => in_array($x['kind'], array('oukyu', 'expert'), true))), 'waiting_reply' => count(array_filter($w, fn($x) => $x['state'] === 'asked')), 'flights_with_missing_records' => count(array_filter(ky_flights(), fn($f) => $f['state'] === 'done' && ky_flight_gaps($f))), 'ai_drafts_waiting' => ky_count("SELECT COUNT(*) FROM insps WHERE status = 'draft'") + ky_count("SELECT COUNT(*) FROM reports WHERE draft <> ''"), 'note' => $note); }
    if ($cmd === 'buildings') return array('buildings' => array_map(fn($s) => array('id' => (int)$s['id'], 'client' => $s['cname'], 'client_kind' => ky_client_kinds()[$s['ckind']] ?? null, 'name' => $s['name'], 'structure' => ky_structs()[$s['struct']] ?? '未確認', 'floors' => $s['floors'] !== '' ? (int)$s['floors'] : null, 'built' => $s['built'] ?: null, 'article12_report' => ky_teiki12()[$s['teiki12']] ?? '未確認', 'every' => ky_every()[$s['every']][0] ?? null, 'state' => $s['state'] === 'use' ? '点検中' : '終わった', 'counts' => ky_site_stat((int)$s['id'])), ky_site_rows('1=1')), 'note' => $note);
    if ($cmd === 'faces') { if (!ky_get('sites', $int('site_id'))) return $bad('site_id の建物が見つかりません', 404); return array('faces' => array_map('ky_mcp_face', ky_faces($int('site_id'))), 'note' => $note); }
    if ($cmd === 'face') { $t = ky_face($int('face_id')); return $t ? array('face' => ky_mcp_face($t), 'inspections' => array_map(fn($v) => ky_mcp_insp($v, $t['kind']), ky_all('SELECT * FROM insps WHERE face_id = ? ORDER BY done_on DESC, id DESC LIMIT 40', array((int)$t['id']))), 'marks' => array_map('ky_mcp_mark', ky_marks((int)$t['id'])), 'works' => array_map('ky_mcp_work', ky_works(0, (int)$t['id'], false)), 'note' => $note) : $bad('face_id の面が見つかりません', 404); }
    if ($cmd === 'due') return array('today' => ky_today(), 'faces' => array_values(array_map(fn($x) => ky_mcp_face($x[2]), array_filter(ky_due_rows(), fn($x) => $x[0] < 3 && (!$int('site_id') || (int)$x[2]['site_id'] === $int('site_id'))))), 'note' => $note);
    if ($cmd === 'works') return array('works' => array_map('ky_mcp_work', ky_works($int('site_id'), 0, empty($a['include_done']))), 'note' => $note);
    if ($cmd === 'flights') return array('flights' => array_map('ky_mcp_flight', ky_flights($int('site_id'))), 'note' => 'この記録は航空法の飛行日誌の代わりではない。');
    if ($cmd === 'report' || $cmd === 'draft_report') {
        $s = ky_get('sites', $int('site_id')); if (!$s) return $bad('site_id の建物が見つかりません', 404); $f = ky_date($str('from')); $t = ky_date($str('to')); if ($f === '' || $t === '' || $f > $t) return $bad('from と to は 2026-04-01 の形で、期間の始まりと終わりを入れてください');
        if ($cmd === 'report') { $m = ky_report_data((int)$s['id'], $f, $t); return array('site' => $s['name'], 'from' => $f, 'to' => $t, 'inspected' => $m['seen'], 'not_inspected' => count(array_filter($m['faces'], fn($x) => !$x['v'] && $x['t']['state'] === 'live')), 'judgements' => array_combine(array_map(fn($k) => ky_judges()[$k][0], array_keys($m['judge'])), array_values($m['judge'])), 'photos' => ky_shots_text($m), 'faces' => array_map(fn($x) => array('face' => ky_mcp_face($x['t']), 'inspection' => $x['v'] ? ky_mcp_insp($x['v'], $x['t']['kind']) : null, 'marks' => array_map(fn($k) => array('no' => $k['m']['no'], 'kind' => ky_mark_kinds()[$k['m']['kind']] ?? null, 'part' => $k['m']['part'], 'now' => $k['now'] ? ky_mcp_obs($k['now']) : 'この期間は見ていない', 'before' => $k['prev'] ? ky_mcp_obs($k['prev']) : null), $x['marks']), 'done_works' => array_map('ky_mcp_work', $x['done']), 'open_works' => array_map('ky_mcp_work', $x['open'])), $m['faces']), 'comment' => $m['report']['comment'] ?? '', 'sent_on' => ($m['report']['sent_on'] ?? '') ?: null, 'note' => $note); }
        $c = $str('comment', 4000); if ($c === '') return $bad('comment を入れてください'); $e = ky_guard(array('まとめ' => $c), false); if ($e !== '') return $bad($e); ky_report_save((int)$s['id'], $f, $t, array('draft' => $c, 'draft_by' => $str('by', 60) ?: 'AI の窓口')); return array('review' => '「報告書」で人が「確かめて報告書に入れる」を押すまで、報告書に入りません。', 'path' => '?p=report&site=' . $s['id'] . '&from=' . $f . '&to=' . $t);
    }
    if ($cmd === 'draft_inspection') {
        $t = ky_face($int('face_id')); if (!$t) return $bad('face_id の面が見つかりません', 404); if ($t['state'] !== 'live') return $bad('この面は「' . ky_states()[$t['state']] . '」なので、点検を入れられません'); $sp = array_merge(ky_spec('insp'), ky_spec('insp2')); $in = array(); foreach ($sp as $f) if (isset($a[$f['k']]) && !in_array($f['k'], array('open_ok', 'memo'), true)) $in[$f['k']] = $a[$f['k']]; [$v, $e] = ky_read($sp, $in); if ($e !== '') return $bad($e);
        $v += ky_read_checks($a['checks'] ?? null, $a['notes'] ?? null, $t['kind']); $v['how'] = ky_read_multi($a['how'] ?? null, ky_hows()); $v['flight_id'] = null; $e = ky_check_insp($v, $t); if ($e !== '') return $bad($e); $id = ky_insert('insps', $v + array('face_id' => (int)$t['id'], 'person' => $str('person', 60), 'status' => 'draft', 'draft_by' => $str('by', 60) ?: 'AI の窓口')); return array('draft_id' => $id, 'result' => ky_result($v, $t['kind'])['text'], 'review' => '台帳のホームの「AI の下書き」で、人が中身を確かめて「確かめて記録にする」を押すまで、期限・報告・直しの一覧に入りません。', 'path' => '?p=insp_edit&id=' . $id, 'note' => $note);
    }
    if ($cmd === 'rules') return array('rules' => array_map(fn($r) => array('title' => $r[0], 'text' => $r[1], 'basis' => $r[2]), ky_rule_rows()), 'ask' => array_map(fn($r) => array('what' => $r[0], 'where' => $r[1]), ky_ask_rows()), 'laws' => ky_laws(), 'sources' => ky_sources(), 'checked_on' => KY_CHECKED_ON, 'note' => $note);
    return $bad('知らない cmd です: ' . mb_substr($cmd, 0, 40));
}

/* ================= デモの見本 ================= */
function ky_demo_seed(PDO $db): void { $f = KY_HOME . '/demo_seed/seed.php'; if (is_file($f)) { require $f; ky_demo_seed_run($db); } }
