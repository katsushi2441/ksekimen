<?php
// デモのトップ：Kurage 石綿事前調査台帳 の説明。台帳の画面は ksekimen.php
$base = is_file(__DIR__ . '/ksekimen_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/ksekimen_seido.php';
require $base . '/ksekimen_print.php';
$url = 'https://proto.exbridge.jp/ksekimen/';
$kapp = '';   // kappstore に出したら id を入れる
$title = 'アスベスト事前調査の記録と石綿事前調査結果報告システムの入力値を台帳で（Kurage 石綿事前調査台帳）';
$desc = '解体・改修工事の石綿（アスベスト）事前調査を台帳で管理するシステムのデモです。工事ごとに調査者と修了番号、書面と目視の結果、部位・建材ごとの有無・みなし・分析と写真を記録し、現場の掲示と事前調査結果の記録を印刷。石綿事前調査結果報告システムに入れる値を転記画面と一括申請用 CSV で出し、報告が要るかの目安、建設リサイクル法の届出の要否と項目、届出と保存の期限まで一覧にします。';
$share = '【Kurage 石綿事前調査台帳】アスベストの事前調査の記録（部位・建材ごとの有無・みなし・分析・写真）から、現場の掲示と記録を印刷し、石綿事前調査結果報告システムに入れる値を CSV で。建設リサイクル法の届出の項目と期限も。';
$faq = array(
    array('事前調査結果の報告はどんな工事で要りますか？', '建築物の解体で解体部分の床面積の合計が80㎡以上、建築物の改修で請負代金の額が100万円以上、告示で定める工作物の解体・改修で請負代金の額が100万円以上の工事です（石綿障害予防規則第4条の2第1項・大気汚染防止法施行規則第16条の11）。元請事業者が、あらかじめ電子情報処理組織（石綿事前調査結果報告システム）で報告します。このシステムは入れた床面積と請負代金から目安を出しますが、最終判断は調査者と元請が行います。'),
    array('石綿事前調査結果報告システムへ自動で送れますか？', '送れません。報告システムには外部から送る API が公開されていないためです。このシステムは、報告システムの画面に転記する値の一覧と、報告システムの一括申請用 CSV（2026年1月5日版の仕様に沿って作った Shift_JIS のファイル）を出します。この CSV を報告システムが実際に取り込めるかは、まだ確かめていません（未確認）。取り込みと送信は、報告システムで人が行います。'),
    array('事前調査は誰が行いますか？', '令和5年10月1日以降に着工する工事では、建築物の事前調査は一般建築物石綿含有建材調査者・特定建築物石綿含有建材調査者など厚生労働大臣・環境大臣が定める者が行います。一戸建て住宅等は一戸建て等石綿含有建材調査者も行えます（石綿障害予防規則第3条第4項・令和2年厚生労働省告示第276号）。このシステムは調査者の区分と講習の修了番号を記録し、一戸建てでないのに一戸建て等の調査者だけのときなどを点検に出します。'),
    array('石綿があるかどうかをシステムが判定しますか？', '判定しません。部位・建材ごとに、調査者が判断した「有」「みなし」「無」と、その根拠（目視・設計図書・分析・製造者の証明・製造年月日）を記録するだけです。記録が足りないとき（「無」なのに根拠に印が無いなど）は点検の一覧に出します。'),
    array('平成18年9月1日以降に着工した建物はどうなりますか？', '新築工事の着工日が平成18年9月1日以降であることを設計図書等の書面で確かめたときは、その方法で事前調査ができます（石綿障害予防規則第3条第3項第3号）。このシステムでは調査の方法で「着工日の確認」を選ぶと、材料ごとの記録を省いた形で記録・掲示・報告の値を作ります。'),
    array('建設リサイクル法の届出もできますか？', '届出が要るかの目安（建築物の解体で床面積80㎡以上、新築・増築で500㎡以上、修繕・模様替等で請負代金1億円以上、その他の工作物で500万円以上。建設リサイクル法施行令第2条）と、届出に書く項目の一覧（分別解体等省令第2条・施行規則第2条）を出します。届出書の様式の写しは作りません。届出は工事に着手する日の7日前までに、発注者が都道府県知事に出します（法第10条第1項。建築主事を置く市町村・特別区の区域では、施行令第9条により原則その市町村・特別区の長）。都道府県や市の条例で別の決まりがあるときは、それに従ってください。'),
    array('データはどこに置かれますか？', '自社のサーバーやレンタルサーバーに置いた PHP と SQLite のファイルに入ります。写真もそのサーバーに置かれ、外部のクラウドサービスへは送りません。AI は使いません（AI から読むだけの窓口 MCP は、合言葉を入れたときだけ開きます）。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 石綿事前調査台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'ksekimen-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 石綿事前調査台帳', 'item' => $url))),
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
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>ksekimen-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>ksekimen-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#8a4b12;--bd:#6b390c;--ink:#211b16;--mut:#665c54;--line:#e6ddd4;--paper:#faf7f3}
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
.eyebrow{display:inline-block;background:#f5e9dc;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #d8cbbf}
.pshare .btn.xb{background:#18211c;color:#fff;border-color:#18211c}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(24,33,28,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3630}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#f5e9dc;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#f6efe7}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3630}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
[hidden]{display:none!important}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:170px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 石綿事前調査台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">解体・改修工事のアスベスト事前調査に</span>
    <h1>アスベスト事前調査の記録から、掲示と報告システムの入力値まで。</h1>
    <p class="lead">工事ごとに、調査者と修了番号、書面と目視の結果、部位・建材ごとの石綿の有無・みなし・分析の結果と写真を記録します。その記録から現場の掲示（A3）と事前調査結果の記録（A4）を印刷し、石綿事前調査結果報告システムに入れる値を転記画面と一括申請用の CSV で出します。報告がまだの工事、届出と保存の期限も一覧で追えます。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-ksekimen'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-ksekimen') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="ksekimen.php">デモを開く</a></div>
    <p class="hint">デモには、架空の解体会社の見本（木造住宅の解体・事務所ビルの改修・店舗の内装改修・倉庫の解体・物置の解体の5件）が入っています。あなた専用のデータで、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">工事台帳</span><h3>報告が要るかの目安</h3><p>建築物か工作物か、解体か改修か、床面積と請負代金から、事前調査結果の報告が要るかの目安と根拠の条文を出します。報告日を入れると「報告済み」になります。</p></div>
  <div class="card"><span class="tag">事前調査の記録</span><h3>部位・建材ごとに写真つき</h3><p>調査者の区分と修了番号、書面調査と目視の結果、材料の種類（報告システムの17区分）・レベル（通称）・有／みなし／無・根拠・分析の機関と方法、写真を記録します。</p></div>
  <div class="card"><span class="tag">掲示と記録の印刷</span><h3>A3 の掲示と A4 の記録</h3><p>現場の掲示（調査終了日・材料ごとの有無の概要・元請と調査者）、写真つきの事前調査結果の記録、発注者への説明の書面の下書きを印刷します。</p></div>
  <div class="card"><span class="tag">報告システム</span><h3>転記画面と一括申請 CSV</h3><p>報告システムの項目の順に、入れる値と空欄を並べます。一括申請用 CSV（Shift_JIS）を工事ごと・報告がまだの工事まとめてで書き出します。送信はしません。</p></div>
  <div class="card"><span class="tag">建設リサイクル法</span><h3>届出の要否と項目</h3><p>特定建設資材を用いた工事の規模から届出の目安を出し、届出に書く項目（分別解体等の計画、工程ごとの作業の内容と方法、再資源化をする施設など）を一覧にします。</p></div>
  <div class="card"><span class="tag">期限</span><h3>届出と保存の期限</h3><p>報告（工事の開始まで）、発注者への説明、届出対象特定工事の届出と計画の届出（14日前）、建設リサイクル法の届出（7日前）、記録の保存（3年）。CSV と AI から読む窓口（MCP）つき。</p></div>
</div></section>

<section><h2>決まりと条文</h2>
<div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>
<?php foreach (ks_rules() as $r): ?><tr><td><?= e($r['what']) ?></td><td><?= e($r['rule']) ?></td><td><?= e($r['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">条文は e-Gov 法令検索（<a href="<?= e(ks_egov_url('sekimen')) ?>" target="_blank" rel="noopener">石綿障害予防規則</a>・<a href="<?= e(ks_egov_url('taiki')) ?>" target="_blank" rel="noopener">大気汚染防止法</a>・<a href="<?= e(ks_egov_url('taikisoku')) ?>" target="_blank" rel="noopener">大気汚染防止法施行規則</a>・<a href="<?= e(ks_egov_url('recycle')) ?>" target="_blank" rel="noopener">建設リサイクル法</a>）で確かめて短くしたものです。要否と期限は目安で、最終判断は調査者・元請が行います。</p>
</section>

<section><h2>印刷できるもの</h2>
<div class="scroll-x"><table><tr><th>書類</th><th>用紙</th><th>根拠</th></tr>
<?php foreach (ks_forms() as $f): ?><tr><td><?= e($f['name']) ?></td><td><?= e(str_replace(array('A3 landscape', 'A4 portrait', 'A4 landscape'), array('A3 横', 'A4 縦', 'A4 横'), $f['size'])) ?></td><td><?= e($f['basis']) ?></td></tr>
<?php endforeach; ?></table></div>
<p class="hint">書式は条文の記載事項に沿って作った独自のものです。届出書など役所の様式の写しではありません。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>工事を登録する</h3><p>工事の名称・場所・工期・床面積・請負代金・着工日を入れると、報告と建設リサイクル法の届出の目安が出ます。</p></div>
  <div class="card"><h3>事前調査を記録する</h3><p>調査者と調査の方法、部位・建材ごとの結果と写真を入れます。足りない記録は点検に出ます。</p></div>
  <div class="card"><h3>掲示を貼り、報告する</h3><p>掲示と記録を印刷し、報告システムに入れる値を転記するか、一括申請用の CSV を報告システムで取り込みます。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>石綿の有無は判定しません</h3><p>有無・みなしは調査者の判断の記録です。報告・届出が要るかと期限は入れた値から出した目安で、最終判断は調査者と元請が行います。都道府県や市の条例の決まりは入っていません。</p></div>
  <div class="card rule"><h3>報告システムへは送りません</h3><p>報告システムには外部から送る API が無いため、転記画面と CSV を出すところまでです。CSV を報告システムが取り込めるかは未確認です。届出や電子申請の代行もしません。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">自社の工事で使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの調査票（Excel など）の取り込み、自社の書式に合わせた掲示や記録の印刷、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=ksekimen-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=ksekimen-demo&amp;subject=<?= rawurlencode('「Kurage 石綿事前調査台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・工事・人名は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
