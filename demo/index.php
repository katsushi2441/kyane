<?php
// デモのトップ：Kurage 屋根外壁点検台帳 の説明。台帳の画面は kyane.php
$base = is_file(__DIR__ . '/kyane_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);
require $base . '/kyane_seido.php';
function ky_disclaimer_lp(): string { return 'この台帳は、見えた範囲の点検の記録です。建物が安全なこと・雨漏りしないことの証明ではなく、建築基準法 第12条の定期報告の調査や、建築士などの調査の代わりにもなりません。'; }
$url = 'https://proto.exbridge.jp/kyane/';
$title = '屋根と外壁の点検の管理システム｜ドローンの写真・傷みの見比べ・飛行の記録・点検の報告書（Kurage 屋根外壁点検台帳）';
$desc = 'ドローンや高所カメラで屋根と外壁を点検する会社のための管理システムのデモです。建物を面ごとに登録し、写真の上に傷みの場所を置いて前回と見比べ、近所の写り込みを隠し、飛行の許可と通報の記録、依頼主への報告書と写真一式の受け渡しまで。';
$share = '【Kurage 屋根外壁点検台帳】ドローン会社が、屋根と外壁の写真を面と場所に結び付けて、前回と見比べて報告するシステムのデモ。近所の写り込みを隠す機能と、工事をせかす言葉を保存しない決まりも入っています。';
$faq = array(
    array('ドローンの写真で、建築基準法の定期報告ができますか？', 'この台帳の点検は、定期報告の調査や報告の代わりになりません。定期報告は、一級・二級建築士か建築物調査員が調査し、特定行政庁に報告します。対象の建物では、画面と報告書にその断りが出ます。'),
    array('屋根や外壁が安全かどうかが分かりますか？', '分かりません。見えた範囲の記録を残すシステムです。外壁の浮きのように写真では決められないものは、近くで確かめるか、建築士などに見てもらう行に回します。'),
    array('点検商法と間違われないための決まりはありますか？', '報告書のはじめに、工事をすすめるものではないこと、見積もりは入っていないこと、写真をそのまま渡すことが必ず印刷されます。工事をせかす言葉と、保険の請求を勧める言葉は、点検の記録と報告書に保存できません。'),
    array('近所の家や人が写ったときはどうしますか？', '写り込みを確かめた印が無い写真は置けません。写っているときは、写真の上で四角に囲むと、大きなます目で塗りつぶして上書きします。元の写真は残しません。撮影の場所（GPS）の情報は、保存のときに落とします。'),
    array('飛行日誌の代わりになりますか？', 'なりません。どの点検がどの飛行の写真かを残す控えです。許可・承認の番号、飛行計画の通報、飛ばす前の確認、近所への知らせのうち、そろっていないものを画面で知らせます。'),
    array('AI から使えますか？', 'Claude などから読む MCP の窓口があります。期限・面・点検・見比べ・直しの経過を読み、点検の記録と報告書のまとめの下書きを作れます。下書きは、人が画面で確かめるまで記録にも報告書にもなりません。依頼主の連絡先と住所、操縦者の名前と番号は、窓口から出しません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 屋根外壁点検台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kyane-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 屋根外壁点検台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kyane-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kyane-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#a4532f;--bd:#6e3318;--ink:#1b2329;--mut:#55626c;--line:#ecdfd6;--paper:#fcf9f6}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#f6e9e0;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #e0c3b2}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(40,25,20,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#f6e9e0;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#f8eee7}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 屋根外壁点検台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">屋根と外壁の点検を仕事にするドローン会社の方へ</span>
    <h1>屋根と外壁の点検を、ドローンの写真から見比べと報告書まで。</h1>
    <p class="lead">建物を「南の屋根」「東の外壁」のように面で登録し、面の写真の上に傷みの場所を置きます。次の年は同じ場所の写真が横に並び、広がったかどうかを見比べられます。飛行の許可と通報、近所への知らせ、直しの経過も、同じ建物につながります。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kyane'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kyane') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kyane.php">デモを開く</a> <a class="btn ghost" href="https://kappstore.exbridge.jp/app.php?id=ae12778c01b5546c#ref=kyane-demo">導入版を見る</a></div>
    <p class="hint">架空の点検会社と、住宅・マンションの見本が入っています。写真は、絵で作った見本です。あなた専用で、2日で消えます。現場担当の画面にも切り替えられます。</p>
  </div>
  <img class="mascot" src="kyane-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">台帳</span><h3>建物を面で登録</h3><p>屋根・屋上・外壁の向き・ベランダごとに、材料、前の塗り替え、下にある物を残します。建物の図に面の印を置けます。</p></div>
  <div class="card"><span class="tag">見比べ</span><h3>同じ場所の写真を並べる</h3><p>面の写真の上を押して傷みの場所を置きます。次の点検では前の写真と大きさが横に出て、変わらない・広がった・直っている、を選びます。</p></div>
  <div class="card"><span class="tag">写り込み</span><h3>近所の家や人を隠す</h3><p>写真の上で囲んだ所を塗りつぶして上書きします。撮影の場所の情報も、保存のときに落とします。</p></div>
  <div class="card"><span class="tag">飛行</span><h3>許可と通報の抜けを知らせる</h3><p>人口集中地区や30m以内などの飛ばし方を選ぶと、許可・承認の番号、飛行計画の通報、飛ばす前の確認のうち、足りないものが出ます。</p></div>
  <div class="card"><span class="tag">経過</span><h3>点検と工事を分けて残す</h3><p>近くで確かめる、建築士などに見てもらう、直す、の経過を追います。工事を請ける会社が点検の会社と同じか別かも、記録と報告書に出ます。</p></div>
  <div class="card"><span class="tag">報告</span><h3>報告書と写真一式を渡す</h3><p>判定のまとめ、前回との見比べ、面ごとの所見と写真を印刷します。渡す写真は一覧つきの ZIP にまとまり、撮った枚数と渡していない枚数も書かれます。</p></div>
</div></section>
<section><h2>決まりと出どころ</h2><div class="scroll-x"><table><tr><th>決まり</th><th>中身</th><th>出どころ</th></tr><?php foreach (ky_rule_rows() as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td></tr><?php endforeach; ?></table></div>
<p class="hint">確かめた日 <?= e(KY_CHECKED_ON) ?>。<?= e(ky_disclaimer_lp()) ?></p></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a></footer>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
