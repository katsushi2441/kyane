<?php
/**
 * Kurage 屋根外壁点検台帳 — 印刷（独自の書式）。依頼主への点検の報告書・1つの面の台帳・点検の用紙。
 * 社内のメモ・現場への連絡・依頼主の連絡先は、報告書に出さない。現場への連絡は、現場で使う点検の用紙だけに出す。
 * 押さなかった項目は「未確認」と印刷し、傷みが無いようには書かない。工事の見積もり・工事のすすめは、この報告書に入れない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function ky_print_head(string $title, bool $land = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN');
    if (!KY_DEMO) header('X-Robots-Tag: noindex');
    $w = $land ? '277mm' : '190mm';
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KY_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Noto Sans CJK JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#f2ece8}'
       . '.sheet{background:#fff;max-width:' . $w . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid #a4532f;padding-left:2mm;break-after:avoid}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}tr{break-inside:avoid}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#f6e9e0;font-weight:700;font-size:8.5pt}thead{display:table-header-group}'
       . '.un{font-weight:700;text-decoration:underline}.foot{font-size:8pt;color:#333;margin-top:3mm;border-top:1px solid #999;padding-top:2mm}.bar{max-width:' . $w . ';margin:10px auto 0;display:flex;gap:8px;flex-wrap:wrap;padding:0 6px}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #a4532f;background:#fff;color:#6e3318;text-decoration:none;cursor:pointer}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}.box{border:1px solid #000;padding:2mm 3mm;margin:0 0 3mm;white-space:pre-wrap}.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3mm;margin:0 0 3mm}.ph figure{margin:0;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:contain;background:#f2f4f3;border:1px solid #999}.ph figcaption{font-size:8pt}'
       . '.map{position:relative;border:1px solid #999;margin:0 0 3mm;break-inside:avoid;max-width:170mm}.map img,.map .blank{display:block;width:100%}.map .blank{aspect-ratio:3/2;background:linear-gradient(#e0d2c8 1px,transparent 1px) 0 0/100% 10%,linear-gradient(90deg,#e0d2c8 1px,transparent 1px) 0 0/6.666% 100%}.pin{position:absolute;transform:translate(-50%,-50%);min-width:6mm;text-align:center;white-space:nowrap;font-size:8.5pt;font-weight:900;line-height:1.3;padding:.4mm 1.4mm;border-radius:99px;border:1.5px solid #333;background:#fff;color:#000;-webkit-print-color-adjust:exact;print-color-adjust:exact}.pin.s-ng,.pin.s-over{background:#000;color:#fff;border-color:#000}.pin.s-near{border-width:3px}.pin.s-unknown{border-style:dashed}.nw{white-space:nowrap}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.ph{grid-template-columns:repeat(2,minmax(0,1fr))}}'
       . '</style></head><body>';
}
function ky_print_bar(string $more = ''): void { echo '<div class="bar"><button onclick="print()">印刷する</button>' . $more . '<a href="' . h(ky_u()) . '">台帳に戻る</a></div><div class="sheet">'; }
function ky_print_foot(string $more = ''): void { echo '<p class="foot">' . ($more !== '' ? h($more) . '<br>' : '') . h(ky_disclaimer()) . '</p></div></body></html>'; }
function ky_un(string $s, string $w = '未確認'): string { return $s !== '' ? nl2br(h($s)) : '<span class="un">' . h($w) . '</span>'; }
function ky_ptable(array $head, array $rows, string $empty): string
{
    if (!$rows) return '<p>' . h($empty) . '</p>';
    $o = '<div class="scroll"><table><thead><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; } return $o . '</tbody></table></div>';
}
/** 報告書のはじめに必ず出す文。点検と工事の契約を分け、依頼主が自分で決められるようにする。 */
function ky_report_notice(): string { return 'この報告書は、見えたことの記録です。工事をすすめるものではなく、工事の見積もりは入っていません。直すかどうか、いつ、どこに頼むかは、依頼主が決めることです。直しを考えるときは、建築士か、複数の専門の会社に現地を見てもらってください。写真は、この報告書と一緒にそのままお渡しします。ほかの会社に見てもらうときにお使いください。'; }
function ky_page_print(int $id): void
{
    $f = ky_get_s('f'); $s = ky_site_rows('s.id = ' . ky_get_i('site'))[0] ?? null;
    if ($f === 'walk' && $s) { ky_print_walk($s); return; }
    if (!ky_office()) { ky_404('この印刷は、事務の人だけが開けます', 403); return; }
    if ($f === 'report' && $s) { $a = ky_date(ky_get_s('from')); $b = ky_date(ky_get_s('to')); if ($a !== '' && $b !== '' && $a <= $b) { ky_print_report($s, $a, $b); return; } }
    if ($f === 'face' && ($t = ky_face($id))) { ky_print_face($t); return; }
    ky_404('印刷するものが見つかりません');
}
function ky_print_from(): string { return '<p class="from">' . h(KY_ORG_NAME) . (KY_ORG_TEL !== '' ? '　' . h(KY_ORG_TEL) : '') . (KY_ORG_NOTE !== '' ? '<br>' . h(KY_ORG_NOTE) : '') . '<br>作成日 ' . h(ky_today()) . '</p>'; }
/** 建物の図（印刷用）。印の濃さで判定を分ける（白黒で刷っても分かるように）。 */
function ky_print_map(int $site): string
{
    $ts = array_filter(ky_faces($site), fn($t) => $t['x'] !== null && $t['state'] === 'live'); if (!$ts) return '';
    $o = '<h2>面の位置</h2><div class="map">' . ky_base_img(ky_base_file('site', $site), ''); foreach ($ts as $t) { $v = ky_last_insp((int)$t['id']); $o .= '<span class="pin s-' . ($v ? ky_judges()[$v['judge']][1] ?? 'unknown' : 'unknown') . '" style="left:' . (float)$t['x'] . '%;top:' . (float)$t['y'] . '%">' . h($t['no']) . '</span>'; }
    return $o . '</div><p>黒の印＝建築士などに見てもらう・早く知らせる　太い枠＝もう一度見る・近くで確かめる　細い枠＝次の点検まで様子を見る　点線＝まだ点検していない（作成日の時点）</p>';
}
/** 面の写真と、傷みの場所の番号（この期間に見た場所を黒で）。 */
function ky_print_face_map(array $t, array $marks): string
{
    if (!$marks) return ''; $o = '<div class="map">' . ky_base_img(ky_base_file('face', (int)$t['id']), ''); foreach ($marks as $k) $o .= '<span class="pin s-' . ($k['m']['state'] === 'fixed' ? 'unknown' : ($k['now'] ? 'ng' : 'near')) . '" style="left:' . (float)$k['m']['x'] . '%;top:' . (float)$k['m']['y'] . '%">' . h($k['m']['no']) . '</span>';
    return $o . '</div><p>黒＝この期間に見た場所　白＝この期間は見ていない場所　点線＝直した場所</p>';
}
/** 項目ごとの所見。未確認・見られないも、そのまま出す。 */
function ky_print_items(array $v, string $kind): string
{
    $ck = ky_json($v['checks']); $nt = ky_json($v['notes']); $rows = array();
    foreach (ky_items_of($kind) as $k => $x) { $m = (string)($ck[$k] ?? ''); $c = $x['c'][$m] ?? null; $rows[] = array(h($x['t']), ($c ? '<b>' . h($c) . '</b>' : ($m === 'none' ? 'なし' : '<span class="un">' . ($m === 'na' ? '見られない' : '未確認') . '</span>')) . (isset($nt[$k]) ? '<br>' . nl2br(h($nt[$k])) : '')); }
    return ky_ptable(array('見た項目', '見えたこと'), $rows, '');
}
function ky_print_works(array $a): string { return ky_ptable(array('種類', 'すること・したこと', '進み具合'), array_map(fn($w) => array(h(ky_work_kinds()[$w['kind']][0] ?? '') . ($w['contract'] !== '' ? '<br>工事：' . h(ky_contracts()[$w['contract']]) : ''), nl2br(h($w['what'])) . ($w['result'] !== '' ? '<br>結果：' . nl2br(h($w['result'])) : ''), h(ky_work_states()[$w['state']] ?? '') . '<br><span class="nw">' . h($w['state'] === 'done' ? $w['done_on'] : ($w['plan_on'] !== '' ? '予定 ' . $w['plan_on'] : '')) . '</span>' . ($w['after_on'] !== '' ? '<br>直したあとを見る<br><span class="nw">' . h($w['after_on']) . '</span>' : '')), $a), '記録はありません。'); }
function ky_print_photos(string $o, int $id, string $d = ''): string { $r = ''; foreach (ky_files($o, $id, true) as $f) if ($f['mime'] === 'image/jpeg') $r .= '<figure><img src="' . h(ky_u('file', array('id' => $f['id']))) . '" alt=""><figcaption>' . h(trim($d . ' ' . $f['caption'])) . ((int)$f['masked'] ? '（写り込みを隠した所あり）' : '') . '</figcaption></figure>'; return $r !== '' ? '<div class="ph">' . $r . '</div>' : ''; }
/** 傷みの場所の表と、前の回と並べた写真。 */
function ky_print_marks(array $marks): string
{
    if (!$marks) return ''; $l = fn(?array $o, string $no) => $o ? h($o['done_on']) . '<br><b>' . h(ky_levels()[$o['level']][0] ?? '') . '</b>' . ($o['size'] !== '' ? '<br>' . h($o['size']) : '') . ($o['note'] !== '' ? '<br>' . nl2br(h($o['note'])) : '') : $no;
    $o = ky_ptable(array('場所', '前に見たとき', '今回', '見比べ'), array_map(fn($k) => array('<b>' . h($k['m']['no'] . ' ' . (ky_mark_kinds()[$k['m']['kind']] ?? '')) . '</b><br>' . h($k['m']['part']), $l($k['prev'], '—'), $l($k['now'], '<span class="un">この期間は見ていない</span>'), $k['now'] ? h(ky_changes()[$k['now']['change']][0] ?? '') : '—'), $marks), '');
    foreach ($marks as $k) { if (!$k['now']) continue; $a = $k['prev'] ? ky_print_photos('obs', (int)$k['prev']['id'], '場所' . $k['m']['no'] . ' 前 ' . $k['prev']['done_on']) : ''; $b = ky_print_photos('obs', (int)$k['now']['id'], '場所' . $k['m']['no'] . ' 今回 ' . $k['now']['done_on']); if ($a . $b !== '') $o .= '<div class="pair">' . str_replace('</div><div class="ph">', '', $a . $b) . '</div>'; } return $o;
}
function ky_print_flights(array $fs): string
{
    return $fs ? '<h2>ドローンの飛行</h2>' . ky_ptable(array('日と時刻', '操縦した人・機体', '当てはまる飛ばし方', '許可・承認', '周りへの知らせ', '事故・異常'), array_map(fn($f) => array('<span class="nw">' . h($f['flown_on']) . '</span><br>' . h($f['t_from'] . ($f['t_to'] !== '' ? '〜' . $f['t_to'] : '')), ky_un($f['pilot']) . '<br>' . h($f['model']), h(ky_multi_text($f['specials'], ky_specials())) ?: '—', ky_un(ky_permits()[$f['permit']] ?? '') . ($f['permit_no'] !== '' ? '<br>' . h($f['permit_no']) : ''), ky_un($f['told']), $f['event'] === 'no' ? 'なかった' : ($f['event'] === 'yes' ? '<b>あった</b><br>' . h($f['event_note']) : '<span class="un">未確認</span>')), $fs), '') : '';
}
function ky_print_report(array $s, string $a, string $b): void
{
    $m = ky_report_data((int)$s['id'], $a, $b); ky_print_head('屋根と外壁の点検の報告 ' . $s['name'] . ' ' . $a); ky_print_bar('<a href="' . h(ky_u('zip', array('site' => $s['id'], 'from' => $a, 'to' => $b))) . '">写真一式（ZIP）</a>'); echo '<style>.pair{border-left:3px solid #a4532f;padding-left:2mm;margin:0 0 3mm}.pair .ph{margin:0}</style><h1>屋根と外壁の点検の報告書</h1><div class="to">' . h($s['cname']) . '　様</div>' . ky_print_from();
    echo '<table><tr><th style="width:42mm">建物</th><td>' . h($s['name']) . ($s['address'] !== '' ? '（' . h($s['address']) . '）' : '') . '</td></tr><tr><th>報告の期間</th><td>' . h($a) . ' 〜 ' . h($b) . '</td></tr><tr><th>点検した面</th><td><b>' . $m['seen'] . ' 面</b></td></tr><tr><th>写真</th><td>' . h(ky_shots_text($m)) . '</td></tr></table><div class="box">' . h(ky_report_notice()) . '</div>'; if (($m['report']['comment'] ?? '') !== '') echo '<h2>まとめ</h2><div class="box">' . h($m['report']['comment']) . '</div>';
    if ($s['teiki12'] === 'yes') echo '<p><span class="un">この建物は、建築基準法 第12条の定期報告の対象と聞いています。</span>この報告書は、その調査と報告の代わりになりません。</p>';
    $j = array(); foreach (ky_judges() as $k => $x) $j[] = array('<b>' . h($x[0]) . '</b>', $m['judge'][$k] . ' 面', h($x[2])); echo '<h2>判定のまとめ</h2>' . ky_ptable(array('判定（次にすること）', '面の数', '中身'), $j, '') . ($m['blank'] ? '<p><span class="un">未確認・見られなかった項目が、のべ ' . $m['blank'] . ' あります</span>（面ごとの表に出しています）。</p>' : '');
    $no = array_filter($m['faces'], fn($x) => !$x['v'] && $x['t']['state'] === 'live'); if ($no) echo '<p><span class="un">この期間に点検していない面：' . count($no) . '</span>（' . h(implode('、', array_map(fn($x) => ky_fname($x['t']), $no))) . '）。いまのようすは分かりません。</p>';
    echo '<h2>面の一覧</h2>' . ky_ptable(array('面', '場所・材料', '判定', '見えたこと', '次に見る日'), array_map(function ($x) { $t = $x['t']; $v = $x['v']; $d = ky_due($t); return array('<b>' . h(ky_fname($t)) . '</b>', h($t['place']) . ($t['material'] !== '' ? '<br>' . h($t['material']) : ''), $v ? h(ky_judges()[$v['judge']][0]) . '<br><span class="nw">' . h($v['done_on']) . '</span>' : ($t['state'] !== 'live' ? h(ky_states()[$t['state']]) . '<br><span class="nw">' . h($t['removed_on']) . '</span>' : '<span class="un">点検していない</span>'), $v ? h(implode('、', $x['r']['found']) ?: $x['r']['text']) : '—', $t['state'] !== 'live' ? '—' : ($d['st'] === 'unknown' ? '<span class="un">未確認</span>' : '<span class="nw">' . h($d['date'] ?: '—') . '</span>')); }, $m['faces']), '面はありません。') . ky_print_map((int)$s['id']);
    foreach ($m['faces'] as $x) {
        $t = $x['t']; $v = $x['v']; if (!$v && !$x['done'] && !$x['open']) continue; $list = array_merge($x['open'], $x['done']);
        echo '<h2>' . h(ky_fname($t)) . ($t['place'] !== '' ? '　' . h($t['place']) : '') . '</h2>';
        if ($v) { echo '<table><tr><th style="width:42mm">点検した日・人</th><td>' . h($v['done_on'] . '　' . $v['person'] . '　' . (ky_insp_kinds()[$v['kind']] ?? '')) . '</td></tr><tr><th>見た方法</th><td>' . h(ky_multi_text($v['how'], ky_hows())) . '</td></tr><tr><th>判定</th><td><b>' . h(ky_judges()[$v['judge']][0]) . '</b>' . ($v['why'] !== '' ? '<br>理由：' . nl2br(h($v['why'])) : '') . ($x['prev'] ? '<br>前の点検（' . h($x['prev']['done_on']) . '）：' . h(ky_judges()[$x['prev']['judge']][0] ?? '') : '') . '</td></tr></table>' . ($v['findings'] !== '' ? '<div class="box">' . h($v['findings']) . '</div>' : '') . ky_print_face_map($t, $x['marks']) . ky_print_marks($x['marks']) . ky_print_items($v, $t['kind']); foreach ($x['vs'] as $y) echo ky_print_photos('insp', (int)$y['id'], $y['done_on']); }
        if ($list) { echo ky_print_works($list); foreach ($list as $w) echo ky_print_photos('work', (int)$w['id'], $w['done_on']); }
    }
    echo ky_print_flights($m['flights']); ky_print_foot('点検の項目のうち、屋根材・外壁・シーリング・軒裏・防水層は、国の既存住宅状況調査方法基準の劣化事象を参考にしています。既存住宅状況調査（講習を修了した建築士が行うもの）ではありません。程度と見比べは写真と目で見た見え方で、測った値ではありません。');
}
/** 1つの面の台帳（社内の控え・依頼主への写しの両方に使えるよう、社内のメモと現場への連絡は出さない）。 */
function ky_print_face(array $t): void
{
    $id = (int)$t['id']; ky_print_head('面の台帳 ' . $t['sname'] . ' ' . ky_fname($t)); ky_print_bar(); echo '<h1>面の台帳　' . h(ky_fname($t)) . '</h1><p>' . h($t['sname']) . '　' . h($t['place']) . '　作成日 ' . h(ky_today()) . '　' . h(KY_ORG_NAME) . '</p><table><tr><th>種類・向き</th><td>' . h(ky_face_kinds()[$t['kind']][0]) . '・' . ky_un(ky_dirs()[$t['dir']] ?? '') . '</td><th>材料</th><td>' . ky_un($t['material']) . '</td></tr><tr><th>おおよその広さ</th><td>' . ky_un($t['area'] !== '' ? $t['area'] . ' m2' : '') . '</td><th>前の塗り替え・葺き替え</th><td>' . ky_un($t['painted']) . '</td></tr><tr><th>下にあるもの</th><td>' . ky_un(ky_multi_text($t['below'], ky_below())) . '</td><th>面の状態</th><td>' . h(ky_states()[$t['state']] . ' ' . $t['removed_on']) . '</td></tr></table>';
    $ms = ky_marks($id); echo '<h2>傷みの場所と見比べ</h2>' . ($ms ? '<div class="map">' . ky_base_img(ky_base_file('face', $id), '') . implode('', array_map(fn($m) => '<span class="pin s-' . ($m['state'] === 'fixed' ? 'unknown' : 'near') . '" style="left:' . (float)$m['x'] . '%;top:' . (float)$m['y'] . '%">' . h($m['no']) . '</span>', $ms)) . '</div>' : '') . ky_ptable(array('場所', '見た日ごとの程度と見比べ', 'いま'), array_map(fn($m) => array('<b>' . h($m['no'] . ' ' . (ky_mark_kinds()[$m['kind']] ?? '')) . '</b><br>' . h($m['part']), implode('<br>', array_map(fn($o) => '<span class="nw">' . h($o['done_on']) . '</span>　' . h((ky_levels()[$o['level']][0] ?? '') . '・' . (ky_changes()[$o['change']][0] ?? '') . ($o['size'] !== '' ? '・' . $o['size'] : '')), ky_obs_list((int)$m['id']))), $m['state'] === 'fixed' ? '直した' : '見ている'), $ms), '傷みの場所の記録はありません。');
    $vs = ky_all("SELECT * FROM insps WHERE face_id = ? AND status = '' ORDER BY done_on DESC, id DESC", array($id)); echo '<h2>点検の履歴</h2>' . ky_ptable(array('点検した日', '点検した人・方法', '判定', '見えたこと', '説明'), array_map(function ($v) use ($t) { $r = ky_result($v, $t['kind']); return array('<span class="nw">' . h($v['done_on']) . '</span>', h($v['person']) . '<br>' . h(ky_multi_text($v['how'], ky_hows())), h(ky_judges()[$v['judge']][0] ?? ''), h(implode('、', $r['found']) ?: $r['text']) . ($r['found'] && ($r['blank'] || $r['na']) ? '<br><span class="un">未確認・見られない ' . (count($r['blank']) + count($r['na'])) . '</span>' : ''), nl2br(h($v['findings']))); }, $vs), '点検の記録はありません。') . '<h2>直しと確かめの経過</h2>' . ky_print_works(ky_works(0, $id, false)); ky_print_foot();
}
/** 現場へ持っていく点検の用紙。前の判定と傷みの場所を付け、書き込む欄を空ける。 */
function ky_print_walk(array $s): void
{
    ky_print_head('点検の用紙 ' . $s['name'], true); ky_print_bar(); echo '<h1>点検の用紙　' . h($s['name']) . '</h1><p>' . h(KY_ORG_NAME) . '　作成日 ' . h(ky_today()) . '　点検した日（　　　　年　　月　　日）　点検した人（　　　　　　　　）</p>' . ($s['note'] !== '' ? '<div class="box">' . h($s['note']) . '</div>' : '') . '<p>承諾：' . ky_un($s['agree']) . '　周りへの知らせ：' . ky_un($s['around']) . '　飛ばす前の確認：' . h(implode('　', array_map(fn($x) => '□' . $x, ky_prechecks()))) . '</p>';
    echo ky_ptable(array('面', '場所・下にあるもの', '前の判定・見えたこと', 'もう一度見る場所（前と同じ向き・近さで撮る）', '見えたこと', '撮った枚数', '判定'), array_map(function ($t) { $v = ky_last_insp((int)$t['id']); $r = $v ? ky_result($v, $t['kind']) : null; $ms = array_filter(ky_marks((int)$t['id']), fn($m) => $m['state'] === 'open'); return array('<b>' . h(ky_fname($t)) . '</b>', h($t['place']) . '<br>下：' . (h(ky_multi_text($t['below'], ky_below())) ?: '未確認') . ($t['note'] !== '' ? '<br>' . nl2br(h($t['note'])) : ''), $v ? h($v['done_on'] . ' ' . (ky_judges()[$v['judge']][0] ?? '')) . '<br>' . h(implode('、', $r['found'])) : '<span class="un">まだ点検していない</span>', implode('<br>', array_map(fn($m) => '□' . h($m['no'] . ' ' . (ky_mark_kinds()[$m['kind']] ?? '') . ' ' . $m['part'] . '（' . ($m['last']['done_on'] ?? '') . ' ' . ($m['last']['size'] ?? '') . '）'), $ms)), '<br><br>', '', ''); }, ky_faces((int)$s['id'], true)), '点検中の面はありません。') . '<p>カメラを近所の窓・庭・人に向けない。見ていない欄は空けたままにする（「なし」と書かない）。落ちそうな物が見えたら、点検を止めて下を空けてもらい、すぐに知らせる。</p>'; ky_print_foot();
}
