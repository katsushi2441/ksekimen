<?php
/**
 * Kurage 石綿事前調査台帳（ksekimen）
 *
 * 解体・改修工事の元請が、工事ごとに石綿（アスベスト）の事前調査の記録（調査者・書面調査と目視調査・部位と建材ごとの石綿の有無・分析・写真）を台帳にし、
 * 現場の掲示と事前調査結果の記録を印刷し、「石綿事前調査結果報告システム」に入れる値の一覧（転記用の画面と一括申請用 CSV）を出す。
 * 報告の要否・建設リサイクル法の届出の要否・期限は、入れた値と条文の数から出した目安（最終判断は調査者・元請）。石綿の有無を判定しない（記録するだけ）。
 *
 *   ?p=            ホーム                ?p=projects    工事             ?p=project&id=  工事（判定・調査・材料・書類）
 *   ?p=rrs&id=     報告システムに入れる値  ?p=recycle&id= 建設リサイクル法  ?p=due          期限の一覧（印刷・CSV）
 *   ?p=print&f=    印刷                  ?p=rules       決まりと出どころ  ?p=settings     自社の情報
 *
 * 置くもの: ksekimen.php / ksekimen_seido.php / ksekimen_rrs.php / ksekimen_print.php / ksekimen-mascot.png / ksekimen_config.php
 * データ : ksekimen_data/（SQLite と写真。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require_once __DIR__ . '/ksekimen_seido.php';
require_once __DIR__ . '/ksekimen_rrs.php';
require_once __DIR__ . '/ksekimen_print.php';
define('KS_HOME', PHP_SAPI === 'cli' && !getenv('KS_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KS_HOME . '/ksekimen_config.php')) require KS_HOME . '/ksekimen_config.php';
function ks_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
ks_def('KS_ORG_NAME', 'サンプル解体工業株式会社');   // 画面と印刷に出す会社の名前（元請）。設定の画面で直せる
ks_def('KS_PASS', '');                                 // 入る合言葉（空のままでは入れない。デモを除く）
ks_def('KS_DATA_DIR', KS_HOME . '/ksekimen_data');
ks_def('KS_DEMO', false);                              // デモ（訪問者ごとに別のデータを作り、2日で消す）
ks_def('KS_MAX_MB', 8);                                // 写真の上限（MB）
ks_def('KS_API_TOKEN', '');                            // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
ks_def('KS_BRAND_COLOR', '#8a4b12');
const KS_NAME = 'Kurage 石綿事前調査台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function ks_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/ksekimen.php'), '?'); }
function ks_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return ks_self() . ($q ? '?' . http_build_query($q) : ''); }
function ks_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function ks_now(): string { return date('Y-m-d H:i:s'); }
function ks_today(): string { return date('Y-m-d'); }
function ks_num($s): ?float
{
    $s = trim(mb_convert_kana((string)$s, 'as', 'UTF-8')); $s = str_replace(array(',', '円', '㎡', 'm2', '−', '－'), array('', '', '', '', '-', '-'), $s);
    return $s === '' || !is_numeric($s) ? null : (float)$s;
}
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・平成・昭和）。読めなければ ''。 */
function ks_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988, '昭和' => 1925, 'S' => 1925);
    if (preg_match('/^(令和|平成|昭和|R|H|S)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function ks_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    if ($ymd >= '1989-01-08') return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
    return '昭和' . ($y - 1925) . '年' . $md;
}
function ks_days(string $from, string $to): int { return (int)round((strtotime($to) - strtotime($from)) / 86400); }
function ks_add_days(string $d, int $n): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? date('Y-m-d', strtotime($d . ' ' . ($n >= 0 ? '+' : '') . $n . ' days')) : ''; }
/** n年後の同じ日（2月29日は2月28日に寄せる）。保存の期限の目安に使う。 */
function ks_add_years(string $d, int $n): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) return '';
    $y = (int)$m[1] + $n; $mo = (int)$m[2]; $dd = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $dd);
}
function ks_yen($n): string { return $n === null || $n === '' ? '（未入力）' : number_format((float)$n) . ' 円'; }
function ks_m2($n): string { return $n === null || $n === '' ? '（未入力）' : rtrim(rtrim(number_format((float)$n, 2, '.', ','), '0'), '.') . ' ㎡'; }

/* ================= 入力欄の決まり ================= */
/** 欄の書き方: k=列 l=見出し t=text|date|select|textarea|num|check|multi o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 sec=見出しだけの行 */
function ks_spec(string $t): array
{
    $kosaku = array(); foreach (ks_kosakubutsu() as $k => $l) $kosaku[] = array('k' => $k, 'l' => $l, 't' => 'check', 'w' => 2, 'only' => 'kosaku');
    $S = array(
        'project' => array_merge(array(
            array('k' => 'name', 'l' => '工事の名称', 'req' => 1, 'w' => 1, 'ph' => '例：（仮称）くらげ町二丁目住宅解体工事'),
            array('k' => 'overview', 'l' => '工事の概要', 't' => 'textarea', 'w' => 1, 'ph' => '例：木造2階建て住宅の解体（延べ112㎡）。屋根・外壁・内装を手作業で取り外したあと、重機で取り壊す'),
            array('k' => 'work_kind', 'l' => '工事の種類', 't' => 'select', 'o' => ks_work_kinds(), 'req' => 1, 'w' => 3), array('k' => 'target', 'l' => '対象', 't' => 'select', 'o' => ks_targets(), 'w' => 3), array('k' => 'status', 'l' => '状態', 't' => 'select', 'o' => ks_statuses(), 'w' => 3),
            array('k' => 'kodate', 'l' => '一戸建て住宅、または共同住宅の住戸の内部の工事', 't' => 'check', 'w' => 1, 'help' => '一戸建て等石綿含有建材調査者が調べられるのは、この工事だけです（令和2年厚生労働省告示第276号）。'),
            array('sec' => '場所と期間'),
            array('k' => 'place_zip', 'l' => '工事場所の郵便番号', 'ph' => '例：460-0001', 'w' => 3), array('k' => 'place_addr1', 'l' => '都道府県・市区町村名等', 'ph' => '例：愛知県名古屋市中区', 'w' => 3), array('k' => 'place_addr2', 'l' => '住所（続き）', 'ph' => '例：三の丸一丁目2-3', 'w' => 3),
            array('k' => 'start_on', 'l' => '工事の実施期間（始め・着工日）', 't' => 'date', 'w' => 3), array('k' => 'end_on', 'l' => '工事の実施期間（終わり）', 't' => 'date', 'w' => 3), array('k' => 'asb_start_on', 'l' => '石綿に関する作業の開始日（あるとき）', 't' => 'date', 'w' => 3, 'help' => '届出・計画の届出の期限（14日前）の目安に使います'),
            array('sec' => '規模（報告・届出の要否の目安に使います）'),
            array('k' => 'demo_area', 'l' => '解体の作業の対象となる床面積の合計（㎡）', 't' => 'num', 'w' => 2, 'help' => '建築物の解体のとき。工事に係る部分だけの合計です'),
            array('k' => 'amount', 'l' => '請負代金の合計（円・税込）', 't' => 'num', 'w' => 2, 'help' => '改修・補修や工作物のとき。材料費を含み、事前調査の費用は含めない額（報告システムのよくある質問）。分けて契約しても1つの契約とみなします'),
            array('sec' => '建物（建築物の概要）'),
            array('k' => 'built_on', 'l' => '新築工事の着工日', 't' => 'date', 'w' => 3, 'help' => '平成18年9月1日以降なら、着工日を書面で確かめる方法によれます'), array('k' => 'built_unknown', 'l' => '着工日が分からない', 't' => 'check', 'w' => 3),
            array('k' => 'post2006_kind', 'l' => '平成18年9月1日以降に着工したもの：当たるもの', 't' => 'select', 'o' => array('' => '') + ks_post2006_kinds(), 'w' => 3),
            array('k' => 'structure', 'l' => '構造', 't' => 'select', 'o' => ks_structures(), 'w' => 3), array('k' => 'fireproof', 'l' => '耐火', 't' => 'select', 'o' => ks_fireproof(), 'w' => 3), array('k' => 'total_area', 'l' => '延べ面積（㎡）', 't' => 'num', 'w' => 3),
            array('k' => 'floors', 'l' => '階数（地上）', 't' => 'num', 'w' => 3), array('k' => 'basement', 'l' => '階数（地下）', 't' => 'num', 'w' => 3), array('k' => 'tokutei_use', 'l' => '特定建設資材（コンクリート・木材など）を用いているか', 't' => 'select', 'o' => ks_tokutei_use(), 'w' => 3, 'help' => '建設リサイクル法の要否の目安に使います'),
            array('sec' => '工作物のとき：当たるもの（石綿則第4条の2第1項第3号の工作物）'),
        ), $kosaku, array(
            array('sec' => '発注者'),
            array('k' => 'client_name', 'l' => '発注者の名称・氏名', 'w' => 2), array('k' => 'client_rep', 'l' => '代表者の氏名（法人のとき）', 'w' => 2),
            array('k' => 'client_zip', 'l' => '郵便番号', 'w' => 3), array('k' => 'client_addr1', 'l' => '都道府県・市区町村名等', 'w' => 3), array('k' => 'client_addr2', 'l' => '住所（続き）', 'w' => 3),
            array('sec' => '報告に使うもの'),
            array('k' => 'labor_no', 'l' => '労働保険番号（14桁）', 'ph' => '例：23-1-01-123456-000', 'w' => 3), array('k' => 'labor_none', 'l' => '労働保険番号なし（又は不明）', 't' => 'check', 'w' => 3), array('k' => 'chief_name', 'l' => '石綿作業主任者の氏名（作業を行うとき）', 'w' => 3),
            array('k' => 'free_note', 'l' => '報告の自由記載欄', 't' => 'textarea', 'w' => 1, 'ph' => '例：煙突断熱材 石綿含有面積：12㎡'),
            array('k' => 'reported_on', 'l' => '報告システムで報告した日', 't' => 'date', 'w' => 3), array('k' => 'report_no', 'l' => '報告システムの受付番号など', 'w' => 3), array('k' => 'explained_on', 'l' => '発注者に書面で説明した日（大防法）', 't' => 'date', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        )),
        'survey' => array(
            array('k' => 'method', 'l' => '調査の方法', 't' => 'select', 'o' => ks_survey_methods(), 'w' => 1),
            array('k' => 'surveyed_from', 'l' => '調査した日（始め）', 't' => 'date', 'w' => 3), array('k' => 'surveyed_to', 'l' => '調査した日（終わり）', 't' => 'date', 'w' => 3), array('k' => 'finished_on', 'l' => '調査終了日', 't' => 'date', 'w' => 3, 'help' => '分析したときは、全ての調査と分析が終わった日のうち遅い日（石綿則第3条第7項）'),
            array('sec' => '調べた人（調査者）'),
            array('k' => 'surveyor_name', 'l' => '事前調査を行った者の氏名', 'w' => 3), array('k' => 'surveyor_cert', 'l' => '修了証明書などの番号', 'w' => 3), array('k' => 'surveyor_org', 'l' => '講習実施機関の名称', 'w' => 3),
            array('k' => 'surveyor_class', 'l' => '区分（講習の種類）', 't' => 'multi', 'o' => ks_surveyor_classes(), 'w' => 1),
            array('k' => 'other_surveyors', 'l' => 'ほかに調べた人（氏名・区分・番号）', 't' => 'textarea', 'w' => 1),
            array('sec' => '結果'),
            array('k' => 'doc_none', 'l' => '設計図書等の文書が無い', 't' => 'check', 'w' => 1),
            array('k' => 'doc_result', 'l' => '書面調査の結果（見た図書と分かったこと）', 't' => 'textarea', 'w' => 2), array('k' => 'visual_result', 'l' => '目視調査の結果', 't' => 'textarea', 'w' => 2),
            array('k' => 'prior_record', 'l' => '前の調査の記録（第3条第3項第1号によるとき）', 'w' => 1),
            array('k' => 'hard_to_see', 'l' => '構造上、目視で確かめられなかった材料の有無と場所', 't' => 'textarea', 'w' => 1, 'help' => '目視できるようになったら調べます（石綿則第3条第9項）'),
            array('sec' => '分析'),
            array('k' => 'analysis_done', 'l' => '分析による調査を行った', 't' => 'check', 'w' => 1),
            array('k' => 'analyst_name', 'l' => '分析調査を行った者の氏名', 'w' => 3), array('k' => 'analyst_belong', 'l' => '所属する機関・法人の名称', 'w' => 3), array('k' => 'analyst_org', 'l' => '分析者の講習実施機関の名称', 'w' => 3),
            array('k' => 'analysis_spots', 'l' => '分析による調査を行った箇所（試料を採った場所）', 't' => 'textarea', 'w' => 2), array('k' => 'analysis_finished_on', 'l' => '分析調査を終えた日', 't' => 'date', 'w' => 2),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'material' => array_merge(array(
            array('k' => 'part', 'l' => '部位・場所', 'req' => 1, 'ph' => '例：2階 事務室 天井', 'w' => 2), array('k' => 'kind', 'l' => '建材の種類（報告システムの分け方）', 't' => 'select', 'o' => array_map(fn($x) => $x['name'], ks_material_kinds()), 'req' => 1, 'w' => 2),
            array('k' => 'name', 'l' => '建材の名称・製品名', 'w' => 3), array('k' => 'level', 'l' => 'レベル（通称・調査者が選ぶ）', 't' => 'select', 'o' => ks_levels(), 'w' => 3), array('k' => 'area', 'l' => '使用面積（㎡・分かるとき）', 't' => 'num', 'w' => 3),
            array('k' => 'result', 'l' => '石綿の有無（調査者の判断を記録）', 't' => 'select', 'o' => ks_results(), 'w' => 2), array('k' => 'visual_hard', 'l' => '目視で確かめられなかった', 't' => 'check', 'w' => 2),
            array('sec' => '「無」と判断した根拠'),
        ), array_map(fn($k, $l) => array('k' => $k, 'l' => $l, 't' => 'check', 'w' => 3), array_keys(ks_bases()), ks_bases()), array(
            array('sec' => '分析'),
            array('k' => 'analyzed', 'l' => '分析した', 't' => 'check', 'w' => 3), array('k' => 'sample_no', 'l' => '試料の番号', 'w' => 3), array('k' => 'analysis_lab', 'l' => '分析機関', 'w' => 3),
            array('k' => 'analysis_method', 'l' => '分析方法', 'ph' => '分析機関の報告書に書かれた方法', 'w' => 2), array('k' => 'analysis_result', 'l' => '分析の結果（報告書の記載）', 'w' => 2),
            array('sec' => '石綿あり・みなしのとき（報告に使います）'),
            array('k' => 'work_method', 'l' => '作業の種類', 't' => 'select', 'o' => ks_work_methods(), 'w' => 2, 'help' => '吹付け材・保温材・煙突断熱材・屋根用折版断熱材・耐火被覆材のとき'), array('k' => 'cutting', 'l' => '切断等の有無', 't' => 'select', 'o' => ks_cutting(), 'w' => 2),
        ), array_map(fn($k, $l) => array('k' => $k, 'l' => $l, 't' => 'check', 'w' => 3), array_keys(ks_measures()), ks_measures()), array(
            array('k' => 'note', 'l' => 'メモ', 'w' => 1),
        )),
        'contractor' => array(
            array('k' => 'name', 'l' => '事業者の名称', 'req' => 1, 'w' => 2), array('k' => 'tel', 'l' => '電話番号', 'w' => 2),
            array('k' => 'labor_no', 'l' => '労働保険番号（14桁）', 'w' => 3), array('k' => 'labor_same', 'l' => '労働保険番号は元請と同じ', 't' => 'check', 'w' => 3), array('k' => 'labor_none', 'l' => '労働保険番号なし（又は不明）', 't' => 'check', 'w' => 3),
            array('k' => 'zip', 'l' => '郵便番号', 'w' => 3), array('k' => 'addr1', 'l' => '都道府県・市区町村名等', 'w' => 3), array('k' => 'addr2', 'l' => '住所（続き）', 'w' => 3),
            array('k' => 'surveyor_name', 'l' => '事前調査を行った者の氏名', 'w' => 2), array('k' => 'surveyor_org', 'l' => '講習実施機関の名称', 'w' => 2),
            array('k' => 'surveyor_class', 'l' => '区分（講習の種類）', 't' => 'multi', 'o' => ks_surveyor_classes(), 'w' => 1),
            array('k' => 'analyst_name', 'l' => '分析調査を行った者の氏名', 'w' => 3), array('k' => 'analyst_org', 'l' => '分析者の講習実施機関の名称', 'w' => 3), array('k' => 'chief_name', 'l' => '石綿作業主任者の氏名', 'w' => 3),
        ),
        'recycle' => array(
            array('k' => 'r_contract', 'l' => '請負契約によるか自ら施工するか', 't' => 'select', 'o' => array('' => '', '請負' => '請負契約による', '自主施工' => '自ら施工する'), 'w' => 3), array('k' => 'r_explained_on', 'l' => '元請から説明を受けた日（法第12条）', 't' => 'date', 'w' => 3), array('k' => 'r_chief', 'l' => '主任技術者・監理技術者の氏名', 'w' => 3),
            array('k' => 'r_tech_manager', 'l' => '技術管理者の氏名（解体工事業の登録で置くとき）', 'w' => 2), array('k' => 'r_schedule', 'l' => '工事着手の時期と工程の概要', 'w' => 2),
            array('k' => 'r_survey', 'l' => '建築物とその周辺・作業場所・搬出経路・残存物品・付着物（吹付け石綿など）の調査の結果', 't' => 'textarea', 'w' => 1),
            array('k' => 'r_measures', 'l' => '工事着手前の措置の内容（作業場所・搬出経路の確保、残存物品の搬出の確認、付着物の除去など）', 't' => 'textarea', 'w' => 1),
            array('k' => 'r_steps', 'l' => '工程の順序、工程ごとの作業内容と分別解体等の方法（手作業／手作業と機械）', 't' => 'textarea', 'w' => 1, 'ph' => '例：①建築設備・内装材の取り外し（手作業）②屋根ふき材の取り外し（手作業）③外装材・上部構造部分の取り壊し（手作業と機械）④基礎・基礎ぐいの取り壊し（手作業と機械）'),
            array('k' => 'r_concrete', 'l' => 'コンクリート（t）', 't' => 'num', 'w' => 3), array('k' => 'r_concrete_iron', 'l' => 'コンクリート及び鉄から成る建設資材（t）', 't' => 'num', 'w' => 3), array('k' => 'r_wood', 'l' => '木材（t）', 't' => 'num', 'w' => 3),
            array('k' => 'r_asphalt', 'l' => 'アスファルト・コンクリート（t）', 't' => 'num', 'w' => 3), array('k' => 'r_parts', 'l' => '発生が見込まれる部分', 'w' => 3), array('k' => 'r_other', 'l' => 'そのほかの措置', 'w' => 3),
            array('k' => 'r_notified_on', 'l' => '発注者が届け出た日', 't' => 'date', 'w' => 3), array('k' => 'r_pref', 'l' => '届け出た先（都道府県・市）', 'w' => 3),
        ),
        'org' => array(
            array('k' => 'org_name', 'l' => '事業者の名称（元請・自社）', 'w' => 2), array('k' => 'org_rep', 'l' => '代表者の氏名', 'w' => 2),
            array('k' => 'org_zip', 'l' => '郵便番号', 'w' => 3), array('k' => 'org_addr1', 'l' => '都道府県・市区町村名等', 'w' => 3), array('k' => 'org_addr2', 'l' => '住所（続き）', 'w' => 3),
            array('k' => 'org_tel', 'l' => '電話番号', 'w' => 3), array('k' => 'org_mail', 'l' => 'メールアドレス', 'w' => 3), array('k' => 'org_permit', 'l' => '建設業の許可（行政庁・番号）', 'w' => 3),
            array('k' => 'org_demo_reg', 'l' => '解体工事業の登録（行政庁・番号・あるとき）', 'w' => 2), array('k' => 'soon_days', 'l' => '「近い」とみる日数', 't' => 'num', 'w' => 2),
            array('k' => 'writer_name', 'l' => '報告の記載担当者の氏名', 'w' => 3), array('k' => 'writer_tel', 'l' => '記載担当者の電話番号', 'w' => 3), array('k' => 'writer_mail', 'l' => '記載担当者のメールアドレス', 'w' => 3),
            array('k' => 'rrs_spec', 'l' => '一括申請 CSV の仕様の版', 't' => 'select', 'o' => array('20260105' => '2026年1月5日版', '2027' => '2027年1月下旬版（1月25日に変わる予定・申請区分の2欄を空にする）'), 'w' => 1),
        ),
    );
    return $S[$t];
}
function ks_cols(string $t): array { return array_values(array_filter(ks_spec($t), fn($f) => isset($f['k']))); }

/* ================= データの置き場 ================= */
function ks_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KS_DEMO) return $id;
    $c = (string)($_COOKIE['ks_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KS_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('ks_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(ks_self())), '/') . '/', 'secure' => ks_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function ks_dir(): string
{
    $d = KS_DATA_DIR . (KS_DEMO ? '/demo/' . ks_sandbox() : '');
    if (!is_dir($d)) {
        mkdir($d, 0700, true);
        if (!is_file(KS_DATA_DIR . '/.htaccess')) file_put_contents(KS_DATA_DIR . '/.htaccess', "Require all denied\n");
        if (KS_DEMO) ks_demo_sweep();
    }
    return $d;
}
function ks_rmtree(string $d): void { foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? ks_rmtree($f) : @unlink($f); @rmdir($d); }
function ks_demo_sweep(): void { foreach (glob(KS_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) ks_rmtree($d); }
function ks_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (!isset($f['k']) || in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $f['k'] . ' ' . ($t === 'num' ? 'REAL' : ($t === 'check' ? 'INTEGER NOT NULL DEFAULT 0' : "TEXT NOT NULL DEFAULT ''")));
        $have[] = $f['k'];
    }
}
function ks_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = ks_dir() . '/ksekimen.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KS_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    ks_ensure_table($db, 'projects', array_merge(ks_spec('project'), ks_spec('recycle')), '');
    ks_ensure_table($db, 'surveys', ks_spec('survey'), 'project_id INTEGER NOT NULL UNIQUE REFERENCES projects(id) ON DELETE CASCADE');
    ks_ensure_table($db, 'materials', ks_spec('material'), 'project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE, photo TEXT NOT NULL DEFAULT \'\', sort INTEGER NOT NULL DEFAULT 0');
    ks_ensure_table($db, 'contractors', ks_spec('contractor'), 'project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE');
    $db->exec('CREATE INDEX IF NOT EXISTS m_p ON materials(project_id); CREATE INDEX IF NOT EXISTS c_p ON contractors(project_id)');
    if ($new && KS_DEMO) ks_demo_seed($db);
    if (KS_DEMO) @touch(ks_dir());
    return $db;
}
function ks_one(string $sql, array $a = array()): ?array { $s = ks_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function ks_all(string $sql, array $a = array()): array { $s = ks_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function ks_exec(string $sql, array $a = array()): void { ks_db()->prepare($sql)->execute($a); }
function ks_set(string $k, ?string $v = null): string
{
    if ($v !== null) { ks_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(ks_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
/** 自社（元請）の情報。名前が空なら設定ファイルの KS_ORG_NAME。 */
function ks_org(): array { $o = array(); foreach (ks_cols('org') as $f) $o[$f['k']] = ks_set($f['k']); if ($o['org_name'] === '') $o['org_name'] = KS_ORG_NAME; return $o; }
function ks_soon_days(): int { $v = (int)ks_set('soon_days'); return $v > 0 ? $v : 14; }
function ks_insert(string $table, array $v): int
{
    $v += array('created_at' => ks_now(), 'updated_at' => ks_now());
    ks_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($v)) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)ks_db()->lastInsertId();
}
function ks_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = ks_now();
    ks_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => $k . ' = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function ks_get(string $table, int $id): ?array { return $id ? ks_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function ks_project(int $id): ?array { return ks_get('projects', $id); }
function ks_projects(bool $active = false): array { return ks_all('SELECT * FROM projects' . ($active ? " WHERE status <> '完了'" : '') . " ORDER BY (status = '完了'), start_on = '', start_on, id DESC"); }
/** 工事の事前調査（無ければ空の行の形で返す）。 */
function ks_survey(int $pid): array
{
    $s = ks_one('SELECT * FROM surveys WHERE project_id = ?', array($pid));
    if ($s) return $s;
    $e = array('id' => 0, 'project_id' => $pid); foreach (ks_cols('survey') as $f) $e[$f['k']] = in_array($f['t'] ?? '', array('check'), true) ? 0 : '';
    $e['method'] = 'full';
    return $e;
}
function ks_materials(int $pid): array { return ks_all('SELECT * FROM materials WHERE project_id = ? ORDER BY sort, id', array($pid)); }
function ks_contractors(int $pid): array { return ks_all('SELECT * FROM contractors WHERE project_id = ? ORDER BY id', array($pid)); }

/* ================= 判定（目安） ================= */
/** 着工日が平成18年9月1日以降で、書面で着工日を確かめる方法によれるか（着工日が分からなければ当たらない）。 */
function ks_simple_route(array $p): bool { return !(int)($p['built_unknown'] ?? 0) && (string)($p['built_on'] ?? '') !== '' && (string)$p['built_on'] >= KS_NEWBUILD_SAFE_FROM; }
function ks_has_kosaku(array $p): bool { foreach (array_keys(ks_kosakubutsu()) as $k) if ((int)($p[$k] ?? 0)) return true; return false; }
/** 事前調査結果の報告が要るか（石綿則第4条の2・大防則第16条の11）。need: true=要る / false=当たらない / null=値が足りない。 */
function ks_report_need(array $p): array
{
    $basis = '石綿則第4条の2第1項・大防則第16条の11第1項';
    if ($p['target'] === '建築物' && $p['work_kind'] === '解体') {
        if ($p['demo_area'] === null || $p['demo_area'] === '') return array('need' => null, 'text' => '建築物の解体です。解体の作業の対象となる床面積の合計を入れると目安を出します（80㎡以上なら報告の対象）。', 'basis' => $basis . '第1号');
        $a = (float)$p['demo_area'];
        return $a >= KS_REPORT_DEMO_M2 ? array('need' => true, 'text' => '建築物の解体で、床面積の合計が ' . ks_m2($a) . '（80㎡以上）です。報告の対象に当たります。', 'basis' => $basis . '第1号')
                                       : array('need' => false, 'text' => '建築物の解体で、床面積の合計が ' . ks_m2($a) . '（80㎡未満）です。報告の規模には当たりません。事前調査・記録・掲示は規模にかかわらず要ります。', 'basis' => $basis . '第1号');
    }
    if ($p['target'] === '工作物' && !ks_has_kosaku($p)) return array('need' => false, 'text' => '工作物ですが、報告の対象の工作物（反応槽・ボイラー・煙突など）に印がありません。当たる工作物なら印を付けてください。事前調査は要ります。', 'basis' => '石綿則第4条の2第1項第3号');
    $no = $p['target'] === '工作物' ? '第3号' : '第2号'; $what = $p['target'] === '工作物' ? '工作物の解体・改修' : '建築物の改修・補修';
    if ($p['amount'] === null || $p['amount'] === '') return array('need' => null, 'text' => $what . 'です。請負代金の合計（税込）を入れると目安を出します（100万円以上なら報告の対象）。', 'basis' => $basis . $no);
    $y = (float)$p['amount'];
    return $y >= KS_REPORT_REPAIR_YEN ? array('need' => true, 'text' => $what . 'で、請負代金の合計が ' . ks_yen($y) . '（100万円以上）です。報告の対象に当たります。', 'basis' => $basis . $no)
                                      : array('need' => false, 'text' => $what . 'で、請負代金の合計が ' . ks_yen($y) . '（100万円未満）です。報告の規模には当たりません。事前調査・記録・掲示は規模にかかわらず要ります。', 'basis' => $basis . $no);
}
/** 建設リサイクル法の届出が要るか（法第9条・第10条・施行令第2条）。条例の基準・税込かどうかは確かめていない。 */
function ks_recycle_need(array $p): array
{
    $basis = '建設リサイクル法第9条・第10条、施行令第2条第1項';
    if (($p['tokutei_use'] ?? '') === '無') return array('need' => false, 'text' => '特定建設資材（コンクリート・コンクリート及び鉄・木材・アスファルト・コンクリート）を用いていないので、対象建設工事には当たりません。', 'basis' => '建設リサイクル法第9条第1項・施行令第1条');
    $unk = ($p['tokutei_use'] ?? '') === '' ? '（特定建設資材を用いているかが未確認です）' : '';
    if ($p['target'] === '建築物' && $p['work_kind'] === '解体') {
        if ($p['demo_area'] === null || $p['demo_area'] === '') return array('need' => null, 'text' => '建築物の解体です。床面積の合計を入れると目安を出します（80㎡以上なら対象建設工事）。', 'basis' => $basis . '第1号');
        $a = (float)$p['demo_area'];
        return array('need' => $a >= KS_RECYCLE_DEMO_M2 ? ($unk ? null : true) : false, 'text' => '建築物の解体で、床面積の合計が ' . ks_m2($a) . ($a >= KS_RECYCLE_DEMO_M2 ? '（80㎡以上）です。対象建設工事に当たります' : '（80㎡未満）です。規模の基準には当たりません') . $unk . '。', 'basis' => $basis . '第1号');
    }
    $line = $p['target'] === '工作物' ? KS_RECYCLE_OTHER_YEN : KS_RECYCLE_REPAIR_YEN; $no = $p['target'] === '工作物' ? '第4号' : '第3号';
    $what = $p['target'] === '工作物' ? '工作物（建築物以外のもの）の工事' : '建築物の改修・補修（新築・増築以外の新築工事等）';
    if ($p['amount'] === null || $p['amount'] === '') return array('need' => null, 'text' => $what . 'です。請負代金を入れると目安を出します（' . number_format($line) . ' 円以上なら対象建設工事）。', 'basis' => $basis . $no);
    $y = (float)$p['amount'];
    return array('need' => $y >= $line ? ($unk ? null : true) : false, 'text' => $what . 'で、請負代金が ' . ks_yen($y) . ($y >= $line ? '（' . number_format($line) . ' 円以上）です。対象建設工事に当たります' : '（' . number_format($line) . ' 円未満）です。規模の基準には当たりません') . $unk . '。', 'basis' => $basis . $no);
}
/** 石綿あり・みなしの材料のうち、大防法の届出対象（施行令第10条の2）に当たるもの。 */
function ks_todokede_materials(array $mats): array { $k = ks_material_kinds(); return array_values(array_filter($mats, fn($m) => !empty($k[$m['kind']]['todokede']) && in_array($m['result'], array('01', '02'), true))); }
/** 労基署への計画の届出（安衛法第88条第3項・安衛則第90条第5号の2・第5号の3）。fuki=吹付け（第5号の2）、hoon=保温材等（第5号の3：著しく発散するおそれがあるときだけ。判断は人）。 */
function ks_keikaku(array $mats): array
{
    $live = array_values(array_filter($mats, fn($m) => in_array($m['result'], array('01', '02'), true)));
    return array('fuki' => array_values(array_filter($live, fn($m) => $m['kind'] === 'fukitsuke')), 'hoon' => array_values(array_filter($live, fn($m) => in_array($m['kind'], array('hoon', 'taika', 'entotsu', 'oriban'), true))));
}
/** 工事ごとの期限の目安。[what, date, basis, who, done, kind]。date が '' のものは日付を出せない（期間の値が足りない）。 */
function ks_deadlines(array $p, array $s, array $mats): array
{
    $out = array(); $start = (string)$p['start_on']; $asb = (string)($p['asb_start_on'] ?: $p['start_on']);
    $rep = ks_report_need($p);
    if ($rep['need'] !== false) $out[] = array('what' => '事前調査結果の報告（報告システム）', 'date' => $start, 'basis' => '石綿則第4条の2（あらかじめ）・大防法第18条の15第6項', 'who' => '元請', 'done' => (string)$p['reported_on'], 'kind' => 'report', 'note' => ($rep['need'] === null ? '規模が入っていないので、要るかは未定。' : '') . '工事の開始より前に。');
    $tod = ks_todokede_materials($mats);
    $setsu = $start;
    if ($tod && $start !== '' && $asb !== '' && ks_days($start, $asb) < KS_TODOKEDE_DAYS) $setsu = ks_add_days($asb, -KS_TODOKEDE_DAYS);
    $out[] = array('what' => '発注者への書面での説明（大防法）', 'date' => $setsu, 'basis' => '大防法第18条の15第1項・大防則第16条の6', 'who' => '元請', 'done' => (string)$p['explained_on'], 'kind' => 'explain', 'note' => '工事の開始の日まで' . ($setsu !== $start ? '（届出対象特定工事で作業を工事開始から14日以内に始めるので、作業開始の14日前まで）' : '') . '。');
    if ($tod) $out[] = array('what' => '届出対象特定工事の届出（都道府県知事等）', 'date' => ks_add_days($asb, -KS_TODOKEDE_DAYS), 'basis' => '大防法第18条の17第1項・施行令第10条の2', 'who' => '発注者', 'done' => '', 'kind' => 'todokede', 'note' => '石綿に関する作業の開始の14日前まで。届け出るのは発注者（元請は書類の準備を手伝う）。');
    $kk = ks_keikaku($mats);
    if ($kk['fuki']) $out[] = array('what' => '計画の届出（労働基準監督署長）', 'date' => ks_add_days($asb, -KS_TODOKEDE_DAYS), 'basis' => '安衛法第88条第3項・安衛則第90条第5号の2', 'who' => '事業者', 'done' => '', 'kind' => 'keikaku', 'note' => '吹き付けられた石綿等の除去・封じ込め・囲い込みの仕事。仕事の開始の14日前まで。');
    elseif ($kk['hoon']) $out[] = array('what' => '計画の届出（労基署）に当たるか確かめる', 'date' => ks_add_days($asb, -KS_TODOKEDE_DAYS), 'basis' => '安衛則第90条第5号の3・石綿則第5条', 'who' => '事業者', 'done' => '', 'kind' => 'keikaku', 'note' => '石綿等の保温材・耐火被覆材等の除去等で、粉じんを著しく発散するおそれがあるときは14日前までに計画の届出。当たらないときも石綿則第5条の届出（あらかじめ）に当たるか確かめる。判断は人。');
    $rc = ks_recycle_need($p);
    if ($rc['need'] !== false) $out[] = array('what' => '建設リサイクル法の届出（都道府県知事・建築主事を置く市町村等の長）', 'date' => ks_add_days($start, -KS_RECYCLE_DAYS), 'basis' => '建設リサイクル法第10条第1項', 'who' => '発注者', 'done' => (string)$p['r_notified_on'], 'kind' => 'recycle', 'note' => ($rc['need'] === null ? '要るかは未定。' : '') . '工事に着手する日の7日前まで。');
    usort($out, fn($a, $b) => ($a['date'] === '' ? '9999' : $a['date']) <=> ($b['date'] === '' ? '9999' : $b['date']));   // 日付の早い順（保存の期限は最後に足す）
    $out[] = array('what' => '事前調査の記録の保存（石綿則）', 'date' => ks_add_years((string)$s['finished_on'], KS_KEEP_YEARS), 'basis' => '石綿則第3条第7項', 'who' => '事業者', 'done' => '', 'kind' => 'keep', 'note' => '調査終了日から3年。');
    $out[] = array('what' => '調査の記録の保存（大防法）', 'date' => ks_add_years((string)$p['end_on'], KS_KEEP_YEARS), 'basis' => '大防法第18条の15第3項・大防則第16条の8', 'who' => '元請', 'done' => '', 'kind' => 'keep', 'note' => '解体等工事が終了した日から3年。');
    return $out;
}
function ks_level(string $date, int $soon): string { if ($date === '') return 'none'; $n = ks_days(ks_today(), $date); return $n < 0 ? 'over' : ($n <= $soon ? 'near' : ''); }
/** 足りないこと・確かめること（記録の点検。法令の判断ではない）。 */
function ks_checks(array $p, array $s, array $mats, array $cons): array
{
    $o = array(); $simple = ks_simple_route($p) && $s['method'] === 'date';
    if ($s['finished_on'] === '') $o[] = '調査終了日が入っていません。';
    if ($s['method'] === 'date' && !ks_simple_route($p)) $o[] = '「着工日を書面で確かめる」方法は、新築工事の着工日が平成18年9月1日以降のときだけです。着工日を確かめてください。';
    if (!$simple && $s['method'] !== 'prior') {
        if ($s['surveyor_name'] === '') $o[] = '事前調査を行った者の氏名が入っていません。';
        $cls = array_filter(explode(' ', (string)$s['surveyor_class']));
        if (!$cls) $o[] = '調査者の区分が入っていません（令和5年10月1日から、決められた者が調べます：石綿則第3条第4項）。';
        elseif ($cls === array('03') && !(int)$p['kodate']) $o[] = '一戸建て等石綿含有建材調査者が調べられるのは、一戸建て住宅と共同住宅の住戸の内部だけです（告示第276号）。';
        if ($p['target'] === '工作物' && !in_array('05', $cls, true)) $o[] = '工作物の調査です。調べた人の区分（工作物石綿事前調査者など）を確かめてください。';
        if ($s['surveyor_cert'] === '') $o[] = '調査者であることを証明する書類（修了証明書など）の番号が入っていません。写しを記録と一緒に保存します（石綿則第3条第7項第11号）。';
        if (!$mats) $o[] = '部位・建材の記録がありません。全ての材料について調べます（石綿則第3条第2項）。';
    }
    $pend = count(array_filter($mats, fn($m) => $m['result'] === ''));
    if ($pend) $o[] = '石綿の有無が決まっていない材料が ' . $pend . ' 件あります（分析するか、ありとみなすか）。';
    foreach ($mats as $m) {
        $nm = $m['part'] . '（' . (ks_material_kinds()[$m['kind']]['name'] ?? '') . '）';
        if ($m['result'] === '03' && !array_filter(array_map(fn($k) => (int)$m[$k], array_keys(ks_bases())))) $o[] = $nm . '：「無」と判断した根拠に印がありません（石綿則第3条第7項第8号）。';
        if (in_array($m['result'], array('01', '02'), true) && !empty(ks_material_kinds()[$m['kind']]['work']) && $m['work_method'] === '') $o[] = $nm . '：作業の種類（除去・封じ込め・囲い込み）が入っていません。';
        if ((int)$m['analyzed'] && $m['analysis_lab'] === '') $o[] = $nm . '：分析したのに分析機関が入っていません。';
    }
    if (array_filter($mats, fn($m) => (int)$m['analyzed']) && !(int)$s['analysis_done']) $o[] = '分析した材料があります。事前調査の「分析による調査を行った」に印を付け、分析者を入れてください。';
    if ((int)$s['analysis_done'] && $s['analyst_name'] === '') $o[] = '分析調査を行った者の氏名が入っていません（石綿則第3条第7項第12号）。';
    if (!(int)$p['labor_none'] && !ks_labor_ok((string)$p['labor_no'])) $o[] = '労働保険番号は14桁です。';
    if (!(int)$p['labor_none'] && $p['labor_no'] === '' && ks_report_need($p)['need']) $o[] = '労働保険番号が入っていません（報告の事項：石綿則第4条の2第2項第1号）。';
    if (trim((string)$s['hard_to_see']) !== '' || array_filter($mats, fn($m) => (int)$m['visual_hard'])) $o[] = '目視で確かめられなかった材料があります。目視できるようになったら調べます（石綿則第3条第9項）。';
    if ($p['start_on'] !== '' && $p['start_on'] >= KS_REPORT_FROM && $p['start_on'] < ks_today() && ks_report_need($p)['need'] && $p['reported_on'] === '') $o[] = '着工日を過ぎていますが、報告した日が入っていません。';
    foreach ($cons as $c) if (!ks_labor_ok((string)$c['labor_no'])) $o[] = $c['name'] . '：労働保険番号は14桁です。';
    return $o;
}

/* ================= 画面の共通部品 ================= */
function ks_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KS_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KS_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#62340b;--ink:#221c17;--mut:#665c53;--line:#e6ddd3;--paper:#faf7f3;--soft:#f5eadf}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:17px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #d8cdc2}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}'
       . '.tag{display:inline-block;border-radius:99px;padding:0 9px;font-size:11.5px;font-weight:800;white-space:nowrap;border:1px solid #d1d5db;background:#eef0f2;color:#4b5563}.tag.r01{background:#fdeaea;color:#8f1d1d;border-color:#eab6b6}.tag.r02{background:#fff1e0;color:#7a3e00;border-color:#efc28a}.tag.r03{background:#e7f6ee;color:#0a5c3b;border-color:#a9d9bf}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.none{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok{background:#e7f6ee;color:#0a5c3b;border:1px solid #a9d9bf}.lv.done{background:#eef0f2;color:#374151;border:1px solid #d1d5db}'
       . '.need{border-radius:12px;padding:10px 14px;margin:8px 0;font-size:14px;border:1px solid var(--line)}.need b.t{display:block;font-size:15px}.need.yes{background:#fff1e0;border-color:#efc28a}.need.no{background:#eef6f1;border-color:#b9d9c5}.need.unk{background:#f3f4f6;border-color:#d1d5db}.need small{color:var(--mut)}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:10px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.sec{grid-column:span 6;margin:16px 0 0;padding-top:8px;border-top:1px dashed var(--line);color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#f6efe7;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}'
       . 'tr.miss td{background:#fff6f0}td.v{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:13px}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#f7f0e8;border:1px solid #e3cdb5;color:#4a2c0c;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f6ee;border:1px solid #9ed3b6;color:#0a5c3b;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . 'ul.chk{margin:6px 0;padding-left:20px;font-size:13.5px}ul.chk li{margin:2px 0}.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto}'
       . '.warn{color:#a11d1d;font-weight:700}img.thumb{max-height:64px;border-radius:6px;border:1px solid var(--line)}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function ks_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'projects' => '工事', 'due' => '期限の一覧', 'rules' => '決まりと出どころ');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(ks_u()) . '"><img src="ksekimen-mascot.png" width="32" height="36" alt="Kurage"><span>' . KS_NAME . '<small>' . h(ks_org()['org_name']) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(ks_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KS_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の解体・リフォーム会社と工事の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。工事や材料を足したり、掲示や記録を印刷したりして試せます。</div>';
}
function ks_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">報告・届出が要るかと期限の表示は、入れた値と条文の数から出した<b>目安</b>です。最終判断は調査者と元請が行ってください。石綿の有無はこのシステムが判定するものではなく、調査者の判断を記録するものです。条文の出どころは <a href="' . h(ks_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . KS_NAME;
    if (!KS_DEMO && ks_in()) echo '　<a href="' . h(ks_u('settings')) . '">自社の情報・設定</a>　<a href="' . h(ks_u('logout')) . '">ログアウト</a>';
    if (KS_DEMO) echo '　<a href="' . h(ks_u('settings')) . '">自社の情報・設定</a><p style="margin:6px 0">これはデモです。<a href="./#ref=ksekimen-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function ks_csrf(): string { if (empty($_SESSION['ks_csrf'])) $_SESSION['ks_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['ks_csrf']) . '">'; }
function ks_csrf_ok(): bool { return isset($_SESSION['ks_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['ks_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function ks_fp(): string { return hash('sha256', KS_HOME . "\0" . (string)KS_PASS); }
function ks_in(): bool { return KS_DEMO || (isset($_SESSION['ks_in']) && hash_equals(ks_fp(), (string)$_SESSION['ks_in'])); }
/** 合言葉の間違いの数（同じ接続元から10分で10回まで）。$add=true で1回足す。 */
function ks_login_fails(bool $add = false): int
{
    $f = ks_dir() . '/login_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $all = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: array()) : array();
    foreach ($all as $k => $ts) { $all[$k] = array_values(array_filter((array)$ts, fn($t) => $t > $now - 600)); if (!$all[$k]) unset($all[$k]); }
    if ($add) { $all[$ip][] = $now; @file_put_contents($f, json_encode($all), LOCK_EX); }
    return count($all[$ip] ?? array());
}
function ks_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function ks_go(string $url): void { header('Location: ' . $url); }
function ks_404(string $why = '見つかりません'): void { http_response_code(404); ks_head($why . '｜' . KS_NAME); ks_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(ks_u()) . '">はじめの画面へ</a></div>'; ks_foot(); }
function ks_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function ks_rtag(string $r): string { return '<span class="tag r' . h($r ?: 'x') . '">' . h(ks_result_short($r)) . '</span>'; }
function ks_need_box(array $n, string $title): string
{
    $cls = $n['need'] === true ? 'yes' : ($n['need'] === false ? 'no' : 'unk'); $t = $n['need'] === true ? '要る（目安）' : ($n['need'] === false ? '当たらない（目安）' : '未定（値が足りない）');
    return '<div class="need ' . $cls . '"><b class="t">' . h($title) . '：' . $t . '</b>' . h($n['text']) . '<br><small>' . h($n['basis']) . '・最終判断は調査者と元請</small></div>';
}
function ks_lv(string $lv, string $date, string $done = ''): string
{
    if ($done !== '') return '<span class="lv done">済み ' . h($done) . '</span>';
    if ($lv === 'none') return '<span class="lv none">日付を出せない</span>';
    $n = ks_days(ks_today(), $date);
    return '<b>' . h($date) . '</b><br>' . ($n < 0 ? '<span class="lv over">' . (-$n) . '日過ぎた</span>' : ($lv === 'near' ? '<span class="lv near">あと' . $n . '日</span>' : '<span class="lv ok">あと' . $n . '日</span>'));
}

/* ----- 欄を描く・読む ----- */
function ks_fields(array $spec, array $v, array $ctx = array()): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        if (isset($f['sec'])) { $o .= '<h3 class="sec">' . h($f['sec']) . '</h3>'; continue; }
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        $help = !empty($f['help']) ? '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>' : '';
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . $help . '</div>'; continue; }
        if ($t === 'multi') {
            $have = array_filter(explode(' ', $val)); $o .= '<div class="' . $w . '"><label class="f">' . $lab . '</label>';
            foreach ($f['o'] as $ok => $ot) $o .= '<label class="c"><input type="checkbox" name="' . h($k) . '[]" value="' . h($ok) . '"' . (in_array((string)$ok, $have, true) ? ' checked' : '') . '> <span>' . h($ot) . '</span></label>';
            $o .= $help . '</div>'; continue;
        }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if ($t === 'select') { $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($f['o'] as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>'; }
        elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : '') . '>' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($t === 'num' && $val !== '' ? rtrim(rtrim(number_format((float)$val, 2, '.', ''), '0'), '.') : $val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'num' ? ' inputmode="decimal"' : '') . '>';
        $o .= $help . '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。日付は Y-m-d に揃える。戻り値は [値, エラー]。 */
function ks_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        if (!isset($f['k'])) continue;
        $k = $f['k']; $t = $f['t'] ?? 'text';
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        if ($t === 'multi') { $sel = array_values(array_intersect(array_map('strval', array_keys($f['o'])), array_map('strval', (array)($src[$k] ?? array())))); sort($sel); $v[$k] = implode(' ', $sel); continue; }
        $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'num') { $n = ks_num($raw); if ($raw !== '' && $n === null && !$err) $err = $f['l'] . 'は数字で入れてください。'; if ($n !== null && $n < 0 && !$err) $err = $f['l'] . 'はマイナスにできません。'; $v[$k] = $n; continue; }
        if ($t === 'date' && $raw !== '') { $d = ks_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) $raw = '';
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . 'を入れてください。';
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KS_WEB_TEST')) {
    session_name('ksekimen_' . substr(hash('sha256', KS_HOME), 0, 12)); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { ks_api_mcp(); exit; }
    if ($p === 'login' || !ks_in()) { ks_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': ks_page_settings(); break;
        case 'rules': ks_page_rules(); break;
        case 'projects': ks_page_projects(); break;
        case 'project': ks_page_project($id); break;
        case 'project_edit': ks_page_project_edit($id); break;
        case 'survey_edit': ks_page_survey_edit($id); break;
        case 'material_edit': ks_page_material_edit($id); break;
        case 'contractor_edit': ks_page_contractor_edit($id); break;
        case 'recycle': ks_page_recycle($id); break;
        case 'rrs': ks_page_rrs($id); break;
        case 'photo': ks_page_photo($id); break;
        case 'due': ks_page_due(); break;
        case 'print': ks_page_print(); break;
        case 'csv': ks_page_csv(); break;
        case 'logout': $_SESSION = array(); ks_go(ks_u()); break;
        default: ks_page_home();
    }
}

/* ================= 画面 ================= */
function ks_page_login(): void
{
    $err = '';
    if (ks_post()) {
        $stop = ks_login_fails() >= 10;
        if (!$stop && KS_PASS !== '' && hash_equals((string)KS_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['ks_in'] = ks_fp(); ks_go(ks_u()); return; }
        $err = $stop ? '合言葉の間違いが続いたため、しばらく止めています。10分ほどたってから入れてください。' : (KS_PASS === '' ? '合言葉（KS_PASS）が設定されていません。ksekimen_config.php に書いてください。' : '合言葉が違います。');
        if (!$stop && KS_PASS !== '') ks_login_fails(true);
        usleep(600000);
    }
    ks_head('ログイン｜' . KS_NAME); ks_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form></div>';
    ks_foot();
}

/** 工事1件のまとめ（ホーム・一覧・期限・MCP で使う）。 */
function ks_summary(array $p): array
{
    $s = ks_survey((int)$p['id']); $m = ks_materials((int)$p['id']);
    $cnt = array('01' => 0, '02' => 0, '03' => 0, '' => 0); foreach ($m as $x) $cnt[$x['result']] = ($cnt[$x['result']] ?? 0) + 1;
    return array('p' => $p, 's' => $s, 'm' => $m, 'cnt' => $cnt, 'report' => ks_report_need($p), 'recycle' => ks_recycle_need($p), 'checks' => ks_checks($p, $s, $m, ks_contractors((int)$p['id'])), 'deadlines' => ks_deadlines($p, $s, $m));
}
function ks_need_tag(?bool $n): string { return $n === true ? '<span class="tag r02">要る</span>' : ($n === false ? '<span class="tag">当たらない</span>' : '<span class="tag">未定</span>'); }
/** 期限の一覧（完了でない工事・済みでないもの・保存の期限は除く）。 */
function ks_due_all(): array
{
    $out = array();
    foreach (ks_projects(true) as $p) { $su = ks_summary($p); foreach ($su['deadlines'] as $d) { if ($d['kind'] === 'keep' || $d['done'] !== '') continue; $d['p'] = $p; $d['lv'] = ks_level($d['date'], ks_soon_days()); $out[] = $d; } }
    usort($out, fn($a, $b) => strcmp($a['date'] ?: '9999', $b['date'] ?: '9999'));
    return $out;
}
function ks_page_home(): void
{
    $ps = ks_projects(true); $due = ks_due_all(); $soon = array_filter($due, fn($d) => in_array($d['lv'], array('over', 'near', 'none'), true));
    $sums = array_map('ks_summary', $ps);
    $needRep = count(array_filter($sums, fn($s) => $s['report']['need'] === true && $s['p']['reported_on'] === ''));
    $pend = array_sum(array_map(fn($s) => $s['cnt'][''], $sums)); $chk = count(array_filter($sums, fn($s) => $s['checks']));
    ks_head('ホーム｜' . KS_NAME); ks_top('');
    echo '<div class="card"><h1>石綿（アスベスト）事前調査の台帳</h1><p class="mut">工事ごとに、事前調査の記録（調査者・書面調査と目視調査・部位と建材ごとの石綿の有無・分析・写真）を残し、現場の掲示と記録を印刷します。石綿事前調査結果報告システムに入れる値は、工事ごとに一覧と一括申請用の CSV で出します。</p>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">' . $st(ks_u('projects'), count($ps), '調査中・着工前・施工中の工事', false) . $st(ks_u('due'), count($soon), '期限が近い・過ぎた・日付を出せないもの')
       . $st(ks_u('projects'), $needRep, '報告が要る（目安）のに報告した日が入っていない工事') . $st(ks_u('projects'), $pend, '石綿の有無が決まっていない材料') . '</div>';
    if (ks_org()['org_addr1'] === '') echo '<div class="note">はじめに「自社の情報・設定」（画面のいちばん下）で、事業者の名称・住所・電話を入れてください。報告システムに入れる値と掲示に使います。</div>';
    echo '</div><div class="card"><div class="bar"><h2 style="margin:0">工事</h2><span style="flex:1"></span><a class="btn sm" href="' . h(ks_u('project_edit')) . '">＋ 工事を足す</a></div>';
    echo ks_projects_table($sums) . '</div>';
    if ($soon) {
        echo '<div class="card"><h2>期限が近いもの</h2><div class="scroll-x"><table><tr><th>期限の目安</th><th>すること</th><th>工事</th></tr>';
        foreach (array_slice(array_values($soon), 0, 10) as $d) echo '<tr><td>' . ks_lv($d['lv'], $d['date']) . '</td><td>' . h($d['what']) . '<br><span class="mut">' . h($d['who']) . '・' . h($d['basis']) . '</span></td><td><a href="' . h(ks_u('project', array('id' => $d['p']['id']))) . '">' . h($d['p']['name']) . '</a></td></tr>';
        echo '</table></div></div>';
    }
    ks_foot();
}
function ks_projects_table(array $sums): string
{
    if (!$sums) return '<p class="mut" style="margin-top:8px">工事がまだありません。</p>';
    $o = '<div class="scroll-x" style="margin-top:8px"><table style="min-width:760px"><tr><th>工事</th><th>種類</th><th>着工</th><th>報告</th><th>建リ法</th><th>材料（有・みなし・無・未定）</th><th>点検</th></tr>';
    foreach ($sums as $s) {
        $p = $s['p'];
        $o .= '<tr><td><a href="' . h(ks_u('project', array('id' => $p['id']))) . '"><b>' . h($p['name']) . '</b></a><br><span class="mut">' . h($p['place_addr1'] . $p['place_addr2']) . '・' . h($p['status']) . '</span></td><td>' . h($p['target'] . 'の' . ($p['work_kind'] === '解体' ? '解体' : '改修')) . '</td><td>' . h($p['start_on']) . '</td>'
            . '<td>' . ($p['reported_on'] !== '' ? '<span class="tag r03">報告済み</span>' : ks_need_tag($s['report']['need'])) . '</td><td>' . ks_need_tag($s['recycle']['need']) . '</td>'
            . '<td>' . ks_rtag('01') . ' ' . $s['cnt']['01'] . '　' . ks_rtag('02') . ' ' . $s['cnt']['02'] . '　' . ks_rtag('03') . ' ' . $s['cnt']['03'] . '　' . ks_rtag('') . ' ' . $s['cnt'][''] . '</td><td>' . ($s['checks'] ? '<span class="lv near">' . count($s['checks']) . '件</span>' : '<span class="lv ok">なし</span>') . '</td></tr>';
    }
    return $o . '</table></div>';
}
function ks_page_projects(): void
{
    $all = ks_projects();
    ks_head('工事｜' . KS_NAME); ks_top('projects');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">工事</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(ks_u('csv', array('t' => 'projects'))) . '">CSV</a><a class="btn gray sm" href="' . h(ks_u('csv', array('t' => 'rrs_bulk'))) . '">報告が要る工事の一括申請 CSV</a><a class="btn sm" href="' . h(ks_u('project_edit')) . '">＋ 工事を足す</a></div>'
       . ks_projects_table(array_map('ks_summary', $all)) . '<p class="mut" style="margin-top:8px">「報告が要る工事の一括申請 CSV」は、報告が要る（目安）で報告した日がまだ入っていない工事を、報告システムの一括申請の形で1つのファイルにまとめます（Shift_JIS）。</p></div>';
    ks_foot();
}
function ks_page_settings(): void
{
    $msg = ''; $err = ''; $v = ks_org();
    if (ks_post()) {
        [$r, $err] = ks_read(ks_spec('org'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        if (!$err) { foreach ($r as $k => $x) ks_set($k, $x === null ? '' : (string)(is_float($x) ? (int)$x : $x)); $msg = '保存しました。'; $v = ks_org(); }
    }
    ks_head('自社の情報・設定｜' . KS_NAME); ks_top('');
    echo '<div class="card"><h1>自社の情報・設定</h1><p class="mut">元請（自社）の情報は、報告システムに入れる値の「元方（元請）事業者」と、掲示・記録・建設リサイクル法の一覧に使います。</p>' . ks_msgs($msg, $err) . '<form method="post">' . ks_csrf() . ks_fields(ks_spec('org'), $v)
       . '<p class="mut">「近い」とみる日数は期限の一覧に使います（初めは14日）。一括申請 CSV の版は、報告システムの仕様の変更（2027年1月下旬の予定。<a href="' . h(KS_RRS_CSV_SPEC_2027) . '" target="_blank" rel="noopener">厚生労働省の案内</a>）に合わせて切り替えます。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form><h2 style="margin-top:18px">合言葉・AI の窓口</h2><p class="mut">ksekimen_config.php に書きます（KS_PASS・KS_API_TOKEN）。</p></div>';
    ks_foot();
}
function ks_page_rules(): void
{
    ks_head('決まりと出どころ｜' . KS_NAME); ks_top('rules');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">条文を短くしたものです。目安で、最終判断は調査者と元請が行います。条文は e-Gov 法令検索で確かめてください。</p><div class="scroll-x"><table><tr><th>こと</th><th>決まり（短くしたもの）</th><th>根拠</th></tr>';
    foreach (ks_rules() as $r) echo '<tr><td><b>' . h($r['what']) . '</b></td><td>' . h($r['rule']) . '</td><td>' . h($r['basis']) . '</td></tr>';
    echo '</table></div><h2 style="margin-top:14px">法令と版（e-Gov 法令API で確かめたもの）</h2><ul class="mut">';
    foreach (KS_EGOV as $k => $e) echo '<li><a href="' . h(ks_egov_url($k)) . '" target="_blank" rel="noopener">' . h($e['name']) . '</a>（' . h($e['ver']) . '）</li>';
    echo '</ul><h2 style="margin-top:14px">報告システムの資料</h2><ul class="mut"><li><a href="' . h(KS_RRS_TOP) . '" target="_blank" rel="noopener">石綿事前調査結果報告システムの案内（厚生労働省）</a></li><li><a href="' . h(KS_RRS_CSV_SPEC) . '" target="_blank" rel="noopener">一括申請用 CSV ファイルの仕様（2026年1月5日版）</a>・<a href="' . h(KS_RRS_CSV_SPEC_2027) . '" target="_blank" rel="noopener">2027年1月下旬に変わる予定の仕様</a></li><li><a href="' . h(KS_RRS_FAQ) . '" target="_blank" rel="noopener">よくある質問（請負代金の合計は消費税を含み、事前調査の費用は含まない）</a></li><li><a href="' . h(KS_KOKUJI_276) . '" target="_blank" rel="noopener">令和2年厚生労働省告示第276号（調査を行う者）</a></li></ul>'
       . '<h2 style="margin-top:14px">このシステムがしないこと</h2><ul class="mut"><li>石綿の有無の判定（調査者の判断を記録するだけです）</li><li>報告システムへの送信（報告システムに API はありません。値の一覧と一括申請用の CSV を出すだけで、取り込めるかは報告システムの画面で確かめてください）</li><li>建設リサイクル法の届出書・大防法の届出書の様式の複製（項目の一覧を出すだけです）</li><li>都道府県・市の条例の上乗せの基準の判定・船舶の工事</li><li>レベル1・2・3 の区分は調査者が選ぶ通称で、法令の言葉ではありません。届出対象の材料かどうかは、建材の種類から大防法施行令第10条の2で出します</li></ul></div>';
    ks_foot();
}

/* ----- 工事 ----- */
function ks_page_project_edit(int $id): void
{
    $p = ks_project($id); if ($id && !$p) { ks_404(); return; }
    $err = ''; $v = $p ?: array('status' => '調査中', 'work_kind' => '解体', 'target' => '建築物');
    if (ks_post()) {
        [$v, $err] = ks_read(ks_spec('project'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $p) { ks_exec('DELETE FROM projects WHERE id = ?', array($id)); foreach (glob(ks_dir() . '/photos/m_*') ?: array() as $f) if (!ks_one('SELECT id FROM materials WHERE photo = ?', array(basename($f)))) @unlink($f); ks_go(ks_u('projects')); return; }
        if (!$err && !ks_labor_ok((string)$v['labor_no'])) $err = '労働保険番号は14桁の数字で入れてください（例：23-1-01-123456-000）。';
        if (!$err && $v['start_on'] !== '' && $v['end_on'] !== '' && $v['end_on'] < $v['start_on']) $err = '工事の実施期間の終わりが始めより前です。';
        if (!$err) { if ($p) ks_update('projects', $id, $v); else $id = ks_insert('projects', $v); ks_go(ks_u('project', array('id' => $id))); return; }
    }
    ks_head(($p ? '工事を直す' : '工事を足す') . '｜' . KS_NAME); ks_top('projects');
    echo '<div class="card"><h1>' . ($p ? '工事を直す' : '工事を足す') . '</h1>' . ks_msgs('', $err) . '<form method="post">' . ks_csrf() . ks_fields(ks_spec('project'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($p ? ks_u('project', array('id' => $id)) : ks_u('projects')) . '">戻る</a>'
       . ($p ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この工事と、事前調査・材料・写真・請負事業者の記録を消します。記録は調査終了日から3年保存する決まりです。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ks_foot();
}
function ks_page_project(int $id): void
{
    $p = ks_project($id); if (!$p) { ks_404(); return; }
    $su = ks_summary($p); $s = $su['s']; $mats = $su['m']; $cons = ks_contractors($id);
    $simple = ks_simple_route($p); $tod = ks_todokede_materials($mats); $kk = ks_keikaku($mats);
    ks_head($p['name'] . '｜' . KS_NAME); ks_top('projects');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ks_u('projects')) . '">← 工事</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($p['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(ks_u('project_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>工事の種類</dt><dd>' . h($p['target'] . 'の' . (ks_work_kinds()[$p['work_kind']] ?? $p['work_kind'])) . '（' . h($p['status']) . '）</dd><dt>場所</dt><dd>' . h(trim($p['place_zip'] . ' ' . $p['place_addr1'] . $p['place_addr2'])) . '</dd>'
       . '<dt>実施期間</dt><dd>' . h($p['start_on']) . '〜' . h($p['end_on']) . ($p['asb_start_on'] ? '（石綿に関する作業の開始 ' . h($p['asb_start_on']) . '）' : '') . '</dd><dt>発注者</dt><dd>' . h($p['client_name']) . '</dd>'
       . '<dt>規模</dt><dd>' . ($p['work_kind'] === '解体' && $p['target'] === '建築物' ? '解体の対象の床面積 ' . h(ks_m2($p['demo_area'])) : '請負代金 ' . h(ks_yen($p['amount']))) . '</dd>'
       . '<dt>新築工事の着工日</dt><dd>' . ((int)$p['built_unknown'] ? '分からない' : h($p['built_on'] ? $p['built_on'] . '（' . ks_wareki((string)$p['built_on']) . '）' : '（未入力）')) . '</dd></dl>';
    echo ks_need_box($su['report'], '事前調査結果の報告');
    if ($simple) echo '<div class="info">新築工事の着工日が平成18年9月1日以降です。着工日を設計図書等の書面で確かめる方法によれます（石綿則第3条第3項第3号）。報告する事項も限られます（第4条の2第2項）。設備のガスケット・グランドパッキンの例外は「当たるもの」で選んでください。</div>';
    if ($tod) echo '<div class="need yes"><b class="t">大防法の届出対象特定工事：当たる材料があります（目安）</b>' . h(implode('、', array_map(fn($m) => $m['part'] . '（' . ks_material_kinds()[$m['kind']]['name'] . '）', $tod))) . '。発注者が作業開始の14日前までに都道府県知事に届け出ます。<br><small>大防法第18条の17・施行令第10条の2</small></div>';
    if ($kk['fuki']) echo '<div class="need yes"><b class="t">労基署への計画の届出：当たる見込み（目安）</b>吹付け材の石綿の除去・封じ込め・囲い込みは、仕事の開始の14日前までに計画を届け出ます。<br><small>安衛法第88条第3項・安衛則第90条第5号の2</small></div>';
    elseif ($kk['hoon']) echo '<div class="need unk"><b class="t">労基署への届出：当たるか確かめる</b>石綿等の保温材・耐火被覆材等の除去等で、粉じんを著しく発散するおそれがあるときは計画の届出（14日前）、当たらなくても石綿則第5条の作業の届出に当たるか確かめてください。<br><small>安衛則第90条第5号の3・石綿則第5条</small></div>';
    echo ks_need_box($su['recycle'], '建設リサイクル法の届出') . '<p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px"><a class="btn sm" href="' . h(ks_u('rrs', array('id' => $id))) . '">報告システムに入れる値</a><a class="btn ghost sm" href="' . h(ks_u('recycle', array('id' => $id))) . '">建設リサイクル法の届出の項目</a></p></div>';
    if ($su['checks']) { echo '<div class="card"><h2>足りないこと・確かめること（' . count($su['checks']) . '）</h2><ul class="chk">'; foreach ($su['checks'] as $c) echo '<li>' . h($c) . '</li>'; echo '</ul></div>'; }
    // 事前調査
    $cls = array_map(fn($c) => ks_surveyor_classes()[$c] ?? $c, array_filter(explode(' ', (string)$s['surveyor_class'])));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">事前調査</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ks_u('survey_edit', array('id' => $id))) . '">' . ($s['id'] ? '直す' : '記録する') . '</a></div>';
    if (!$s['id']) echo '<p class="mut" style="margin-top:8px">まだ記録がありません。調査の方法・調査者・書面調査と目視調査の結果を入れます。</p>';
    else echo '<dl class="meta" style="margin-top:8px"><dt>方法</dt><dd>' . h(ks_survey_methods()[$s['method']] ?? '') . '</dd><dt>調査した日</dt><dd>' . h($s['surveyed_from']) . ($s['surveyed_to'] && $s['surveyed_to'] !== $s['surveyed_from'] ? '〜' . h($s['surveyed_to']) : '') . '</dd><dt>調査終了日</dt><dd>' . h($s['finished_on'] ?: '（未入力）') . '</dd>'
       . '<dt>調査者</dt><dd>' . h($s['surveyor_name']) . ($cls ? '（' . h(implode('・', $cls)) . '）' : '') . ($s['surveyor_cert'] ? '　番号 ' . h($s['surveyor_cert']) : '') . '</dd>' . ((int)$s['analysis_done'] ? '<dt>分析</dt><dd>' . h($s['analyst_name']) . '（' . h($s['analyst_belong']) . '）</dd>' : '') . '</dl>';
    echo '</div>';
    // 材料
    echo '<div class="card"><div class="bar"><h2 style="margin:0">部位・建材（' . count($mats) . '）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ks_u('csv', array('t' => 'materials', 'id' => $id))) . '">CSV</a><a class="btn sm" href="' . h(ks_u('material_edit', array('project' => $id))) . '">＋ 部位・建材を足す</a></div>';
    if (!$mats) echo '<p class="mut" style="margin-top:8px">' . ($simple ? '着工日を書面で確かめる方法によるときは、材料ごとの記録は要りません（記録する事項は第3条第7項第1号〜第4号）。' : 'まだありません。部位ごとに、建材の種類と石綿の有無（調査者の判断）を記録します。') . '</p>';
    else {
        echo '<div class="scroll-x" style="margin-top:8px"><table style="min-width:620px"><tr><th>部位・場所</th><th>建材</th><th>有無</th><th>根拠・分析</th><th>写真</th></tr>';
        foreach ($mats as $m) {
            $kd = ks_material_kinds()[$m['kind']] ?? array('name' => $m['kind'], 'todokede' => false);
            $bs = array(); foreach (ks_bases() as $bk => $bt) if ((int)$m[$bk]) $bs[] = $bt;
            echo '<tr><td><a href="' . h(ks_u('material_edit', array('id' => $m['id']))) . '"><b>' . h($m['part']) . '</b></a>' . ((int)$m['visual_hard'] ? '<br><span class="warn mut">目視で確かめられなかった</span>' : '') . '</td><td>' . h($kd['name']) . ($m['name'] ? '<br><span class="mut">' . h($m['name']) . '</span>' : '') . ($m['level'] ? '<br><span class="mut">レベル' . h($m['level']) . '（通称）</span>' : '') . ($kd['todokede'] ? '<br><span class="mut">届出対象の材料（施行令第10条の2）</span>' : '') . '</td>'
               . '<td>' . ks_rtag((string)$m['result']) . '</td><td>' . h(implode('・', $bs)) . ((int)$m['analyzed'] ? '<br><span class="mut">分析：' . h($m['analysis_lab']) . ' ' . h($m['analysis_result']) . '</span>' : '') . '</td><td>' . ($m['photo'] ? '<img class="thumb" src="' . h(ks_u('photo', array('id' => $m['id']))) . '" alt="' . h($m['part']) . 'の写真">' : '') . '</td></tr>';
        }
        echo '</table></div>';
    }
    echo '</div>';
    // 書類
    echo '<div class="card"><h2>印刷する</h2><p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap">';
    foreach (ks_forms() as $k => $f) echo '<a class="btn gray sm" target="_blank" href="' . h(ks_u('print', array('f' => $k, 'id' => $id))) . '">' . h($f['name']) . '</a>';
    echo '</p><p class="mut">掲示は ' . KS_SIGN_SIZE . 'の大きさで（大防則第16条の9）。印刷の設定で用紙を A3 にしてください。</p></div>';
    // 期限
    echo '<div class="card"><h2>期限の目安</h2><div class="scroll-x"><table style="min-width:600px"><tr><th>期限</th><th>すること</th><th>誰が</th><th>根拠</th></tr>';
    foreach ($su['deadlines'] as $d) echo '<tr><td>' . ($d['kind'] === 'keep' ? ($d['date'] ? '<b>' . h($d['date']) . '</b>まで' : '<span class="lv none">日付を出せない</span>') : ks_lv(ks_level($d['date'], ks_soon_days()), $d['date'], $d['done'])) . '</td><td>' . h($d['what']) . '<br><span class="mut">' . h($d['note']) . '</span></td><td>' . h($d['who']) . '</td><td class="mut">' . h($d['basis']) . '</td></tr>';
    echo '</table></div></div>';
    // 請負事業者
    echo '<div class="card"><div class="bar"><h2 style="margin:0">請負事業者（報告に入れる下請・' . count($cons) . '）</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(ks_u('contractor_edit', array('project' => $id))) . '">＋ 足す</a></div>';
    if ($cons) { echo '<ul class="chk">'; foreach ($cons as $c) echo '<li><a href="' . h(ks_u('contractor_edit', array('id' => $c['id']))) . '">' . h($c['name']) . '</a>' . ($c['chief_name'] ? '（石綿作業主任者 ' . h($c['chief_name']) . '）' : '') . '</li>'; echo '</ul>'; }
    else echo '<p class="mut" style="margin-top:8px">工事の一部を請け負わせるときは、元請がまとめて報告します（石綿則第4条の2第5項）。報告に入れる請負事業者をここに足します。</p>';
    echo '</div>';
    ks_foot();
}
function ks_page_survey_edit(int $pid): void
{
    $p = ks_project($pid); if (!$p) { ks_404(); return; }
    $s = ks_survey($pid); $err = ''; $v = $s;
    if (ks_post()) {
        [$v, $err] = ks_read(ks_spec('survey'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        if (!$err && $v['surveyed_from'] !== '' && $v['finished_on'] !== '' && $v['finished_on'] < $v['surveyed_from']) $err = '調査終了日が調査した日より前です。';
        if (!$err) { if ($s['id']) ks_update('surveys', (int)$s['id'], $v); else ks_insert('surveys', $v + array('project_id' => $pid)); ks_go(ks_u('project', array('id' => $pid))); return; }
    }
    ks_head('事前調査の記録｜' . KS_NAME); ks_top('projects');
    echo '<div class="card"><h1>事前調査の記録</h1><p class="mut">工事：' . h($p['name']) . '</p>' . ks_msgs('', $err);
    if (ks_simple_route($p)) echo '<div class="info">新築工事の着工日（' . h($p['built_on']) . '）が平成18年9月1日以降です。「着工日を書面で確かめる」方法によれます。</div>';
    echo '<form method="post">' . ks_csrf() . ks_fields(ks_spec('survey'), $v) . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(ks_u('project', array('id' => $pid))) . '">戻る</a></p></form></div>';
    ks_foot();
}
function ks_page_material_edit(int $id): void
{
    $m = ks_get('materials', $id); if ($id && !$m) { ks_404(); return; }
    $pid = $m ? (int)$m['project_id'] : (int)($_GET['project'] ?? 0); $p = ks_project($pid); if (!$p) { ks_404(); return; }
    $err = ''; $v = $m ?: array('kind' => 'other', 'result' => '');
    if (ks_post()) {
        [$v, $err] = ks_read(ks_spec('material'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $m) { if ($m['photo']) @unlink(ks_dir() . '/photos/' . basename((string)$m['photo'])); ks_exec('DELETE FROM materials WHERE id = ?', array($id)); ks_go(ks_u('project', array('id' => $pid))); return; }
        elseif (!empty($_POST['del_photo']) && $m && $m['photo']) { @unlink(ks_dir() . '/photos/' . basename((string)$m['photo'])); ks_update('materials', $id, array('photo' => '')); ks_go(ks_u('material_edit', array('id' => $id))); return; }
        if (!$err) {
            if ($m) ks_update('materials', $id, $v); else $id = ks_insert('materials', $v + array('project_id' => $pid, 'sort' => (int)(ks_one('SELECT MAX(sort) n FROM materials WHERE project_id = ?', array($pid))['n'] ?? 0) + 1));
            $perr = ks_photo_save($id, $_FILES['photo'] ?? null);
            if (!empty($_POST['again'])) { ks_go(ks_u('material_edit', array('project' => $pid, 'perr' => $perr))); return; }
            ks_go($perr === '' ? ks_u('project', array('id' => $pid)) : ks_u('material_edit', array('id' => $id, 'perr' => $perr))); return;
        }
    }
    if (isset($_GET['perr']) && $_GET['perr'] !== '') $err = (string)$_GET['perr'];
    ks_head('部位・建材｜' . KS_NAME); ks_top('projects');
    echo '<div class="card"><h1>' . ($m ? '部位・建材を直す' : '部位・建材を足す') . '</h1><p class="mut">工事：' . h($p['name']) . '</p>' . ks_msgs('', $err)
       . '<div class="info">石綿の有無は、調査者の判断を記録する欄です。このシステムは判定しません。分からないときは分析するか、石綿ありとみなします（石綿則第3条第5項）。</div>'
       . '<form method="post" enctype="multipart/form-data">' . ks_csrf() . ks_fields(ks_spec('material'), $v)
       . '<label class="f">写真（JPEG／PNG／WebP・' . KS_MAX_MB . 'MB まで）</label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">'
       . ($m && $m['photo'] ? '<p style="margin-top:6px"><img src="' . h(ks_u('photo', array('id' => $id))) . '" alt="写真" style="max-height:200px;border-radius:8px"> <button class="btn gray sm" name="del_photo" value="1">写真を外す</button></p>' : '')
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button>' . (!$m ? '<button class="btn ghost" name="again" value="1">保存して続けて足す</button>' : '') . '<a class="btn gray" href="' . h(ks_u('project', array('id' => $pid))) . '">戻る</a>'
       . ($m ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この部位・建材の記録と写真を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ks_foot();
}
function ks_photo_save(int $id, ?array $f): string
{
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return '';
    if ($f['error'] !== UPLOAD_ERR_OK) return '写真を受け取れませんでした（大きすぎるかもしれません）。';
    if ($f['size'] > KS_MAX_MB * 1048576) return '写真は ' . KS_MAX_MB . 'MB までです。';
    $info = @getimagesize($f['tmp_name']); $ext = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp')[$info[2] ?? 0] ?? '';
    if ($ext === '') return '写真は JPEG・PNG・WebP にしてください。';
    $dir = ks_dir() . '/photos'; if (!is_dir($dir)) mkdir($dir, 0700, true);
    foreach (glob($dir . '/m_' . $id . '.*') ?: array() as $old) @unlink($old);
    $to = $dir . '/m_' . $id . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $to) && !copy($f['tmp_name'], $to)) return '写真を保存できませんでした。';
    ks_update('materials', $id, array('photo' => 'm_' . $id . '.' . $ext));
    return '';
}
function ks_page_photo(int $id): void
{
    $r = ks_get('materials', $id); $f = $r && $r['photo'] ? ks_dir() . '/photos/' . basename((string)$r['photo']) : '';
    if (!$f || !is_file($f)) { http_response_code(404); return; }
    header('Content-Type: ' . (array('jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp')[pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream')); header('Cache-Control: private, max-age=300'); header('X-Content-Type-Options: nosniff');
    readfile($f);
}
function ks_page_contractor_edit(int $id): void
{
    $c = ks_get('contractors', $id); if ($id && !$c) { ks_404(); return; }
    $pid = $c ? (int)$c['project_id'] : (int)($_GET['project'] ?? 0); $p = ks_project($pid); if (!$p) { ks_404(); return; }
    $err = ''; $v = $c ?: array();
    if (ks_post()) {
        [$v, $err] = ks_read(ks_spec('contractor'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) { ks_exec('DELETE FROM contractors WHERE id = ?', array($id)); ks_go(ks_u('project', array('id' => $pid))); return; }
        if (!$err && !ks_labor_ok((string)$v['labor_no'])) $err = '労働保険番号は14桁の数字で入れてください。';
        if (!$err && !$c && count(ks_contractors($pid)) >= 100) $err = '報告システムの一括申請に入る請負事業者は100までです。';
        if (!$err) { if ($c) ks_update('contractors', $id, $v); else ks_insert('contractors', $v + array('project_id' => $pid)); ks_go(ks_u('project', array('id' => $pid))); return; }
    }
    ks_head('請負事業者｜' . KS_NAME); ks_top('projects');
    echo '<div class="card"><h1>' . ($c ? '請負事業者を直す' : '請負事業者を足す') . '</h1><p class="mut">工事：' . h($p['name']) . '</p>' . ks_msgs('', $err) . '<form method="post">' . ks_csrf() . ks_fields(ks_spec('contractor'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(ks_u('project', array('id' => $pid))) . '">戻る</a>' . ($c ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'消しますか？\')">消す</button>' : '') . '</p></form></div>';
    ks_foot();
}

/* ----- 建設リサイクル法 ----- */
/** 届出に要る情報の一覧（法第10条第1項・分別解体等省令第2条第1項・施行規則第2条第2項）。[項目, 値, 根拠] */
function ks_recycle_items(array $p, array $s, array $mats): array
{
    $org = ks_org(); $demo = $p['work_kind'] === '解体';
    $vol = array(); foreach (array('r_concrete' => 'コンクリート', 'r_concrete_iron' => 'コンクリート及び鉄から成る建設資材', 'r_wood' => '木材', 'r_asphalt' => 'アスファルト・コンクリート') as $k => $t) if ($p[$k] !== null && $p[$k] !== '') $vol[] = $t . ' ' . rtrim(rtrim(number_format((float)$p[$k], 2), '0'), '.') . ' t';
    $fuchaku = array_values(array_filter($mats, fn($m) => in_array($m['result'], array('01', '02'), true)));
    return array(
        array('発注者（自主施工者）の氏名・名称・住所、法人は代表者の氏名', trim($p['client_name'] . ' ' . $p['client_rep'] . ' ' . $p['client_zip'] . ' ' . $p['client_addr1'] . $p['client_addr2']), '省令第2条第1項第1号'),
        array('工事の名称・場所', $p['name'] . ' / ' . trim($p['place_addr1'] . $p['place_addr2']), '同第2号'),
        array('工事の種類', $p['target'] . 'の' . ($demo ? '解体工事' : '新築工事等（改修・補修）'), '同第3号'),
        array('工事の規模', $demo && $p['target'] === '建築物' ? '床面積の合計 ' . ks_m2($p['demo_area']) : '請負代金 ' . ks_yen($p['amount']), '同第4号'),
        array('請負契約によるか自ら施工するか', (string)$p['r_contract'], '同第5号'),
        array('元請業者の商号・住所・代表者の氏名', trim($org['org_name'] . ' ' . $org['org_zip'] . ' ' . $org['org_addr1'] . $org['org_addr2'] . ' ' . $org['org_rep']), '同第6号'),
        array('建設業の許可をした行政庁と許可番号、主任技術者・監理技術者の氏名', trim($org['org_permit'] . ' ' . $p['r_chief']), '同第7号'),
        array('解体工事業の登録をした行政庁と登録番号、技術管理者の氏名（登録のとき）', trim($org['org_demo_reg'] . ' ' . $p['r_tech_manager']), '同第8号'),
        array('元請業者から説明（法第12条第1項）を受けた年月日', (string)$p['r_explained_on'], '同第9号'),
        array($demo ? '解体する建築物等の構造' : '使用する特定建設資材の種類', $demo ? (ks_structures()[$p['structure']] ?? '') : '', '法第10条第1項第1号・第2号'),
        array('工事着手の時期と工程の概要', trim($p['start_on'] . ' ' . $p['r_schedule']), '法第10条第1項第3号'),
        array('分別解体等の計画：建築物等・周辺・作業場所・搬出経路・残存物品・付着物の調査の結果', (string)$p['r_survey'] . ($fuchaku ? '（石綿の事前調査で、石綿あり・みなしの材料 ' . count($fuchaku) . ' 件）' : ''), '法第10条第1項第4号・施行規則第2条第2項第2号'),
        array('分別解体等の計画：工事着手前の措置の内容', (string)$p['r_measures'], '施行規則第2条第2項第3号'),
        array('分別解体等の計画：' . ($demo ? '工程の順序、工程ごとの作業内容と分別解体等の方法' : '工程ごとの作業内容'), (string)$p['r_steps'], '施行規則第2条第2項第4号・第5号'),
        array($demo ? '解体する建築物等に用いられた建設資材の量の見込み（特定建設資材廃棄物の種類ごと）と発生が見込まれる部分' : '副次的に生ずる特定建設資材廃棄物の量の見込み', trim(implode('、', $vol) . ' ' . $p['r_parts']), '法第10条第1項第5号・施行規則第2条第2項第6号・第7号'),
        array('そのほか分別解体等の適正な実施を確保するための措置', (string)$p['r_other'], '施行規則第2条第2項第8号'),
        array('添付：建築物等の設計図または現状を示す明瞭な写真', '（届出書に添える）', '省令第2条第3項'),
    );
}
function ks_page_recycle(int $id): void
{
    $p = ks_project($id); if (!$p) { ks_404(); return; }
    $err = ''; $msg = ''; $v = $p;
    if (ks_post()) {
        [$r, $err] = ks_read(ks_spec('recycle'), $_POST);
        if (!ks_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        if (!$err) { ks_update('projects', $id, $r); $msg = '保存しました。'; $p = ks_project($id); }
        $v = $r + $p;
    }
    $n = ks_recycle_need($p); $items = ks_recycle_items($p, ks_survey($id), ks_materials($id));
    ks_head('建設リサイクル法の届出の項目｜' . KS_NAME); ks_top('projects');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ks_u('project', array('id' => $id))) . '">← ' . h($p['name']) . '</a></p><div class="card"><h1>建設リサイクル法の届出の項目</h1>' . ks_msgs($msg, $err) . ks_need_box($n, '届出')
       . '<p class="mut">届け出るのは発注者（自主施工者）で、工事に着手する日の7日前までです（法第10条第1項）。元請は、発注しようとする者に第10条第1項第1号〜第5号の事項を書面で説明します（法第12条第1項）。届出書は、都道府県・市の窓口の様式を使ってください。ここでは届出書の書式は複製せず、要る情報を項目の一覧にしています。規模の基準は都道府県の条例で違うことがあります（法第9条第4項）。請負代金を税込・税抜のどちらで見るかは、このシステムでは確かめていません（未確認）。届出先に確かめてください。</p>'
       . '<p class="noprint"><a class="btn gray sm" target="_blank" href="' . h(ks_u('print', array('f' => 'recycle', 'id' => $id))) . '">項目の一覧を印刷</a></p>'
       . '<div class="scroll-x"><table><tr><th>項目</th><th>この工事の値</th><th>根拠</th></tr>';
    foreach ($items as $it) echo '<tr' . (trim((string)$it[1]) === '' ? ' class="miss"' : '') . '><td>' . h($it[0]) . '</td><td>' . (trim((string)$it[1]) === '' ? '<span class="lv none">未入力</span>' : nl2br(h($it[1]))) . '</td><td class="mut">' . h($it[2]) . '</td></tr>';
    echo '</table></div></div><div class="card"><h2>届出に使う情報を入れる</h2><form method="post">' . ks_csrf() . ks_fields(ks_spec('recycle'), $v) . '<p style="margin-top:14px"><button class="btn">保存</button></p></form><p class="mut">発注者・工事の名称・場所・規模・構造は「工事を直す」で、元請の許可・登録は「自社の情報・設定」で入れます。</p></div>';
    ks_foot();
}

/* ----- 報告システムに入れる値 ----- */
function ks_rrs_for(int $pid): array
{
    $p = ks_project($pid);
    return ks_rrs_rows(ks_org(), $p, ks_survey($pid), ks_materials($pid), ks_contractors($pid), ks_set('rrs_spec') ?: '20260105');
}
function ks_page_rrs(int $id): void
{
    $p = ks_project($id); if (!$p) { ks_404(); return; }
    $rows = ks_rrs_for($id); $miss = ks_rrs_missing($rows); $rep = ks_report_need($p);
    ks_head('報告システムに入れる値｜' . KS_NAME); ks_top('projects');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(ks_u('project', array('id' => $id))) . '">← ' . h($p['name']) . '</a></p><div class="card"><h1>石綿事前調査結果報告システムに入れる値</h1>' . ks_need_box($rep, '報告')
       . '<p class="mut">報告システム（厚生労働省・環境省）に入れる値を、報告システムの「一括申請用 CSV」の項目の並び（' . (ks_set('rrs_spec') === '2027' ? '2027年1月下旬版' : '2026年1月5日版') . '）で出しています。画面を見ながら転記するか、CSV を報告システムの「一括申請」で読み込みます。報告システムには API が無いので、このシステムから送ることはしません。CSV を報告システムが読み込めるかは【未確認】です（当社は報告システムの実機で試していません）。読み込む前に、報告システムの画面で確かめてください。報告システムの「エントリーのアカウント」は、一括申請で出せるのが1件だけです（操作マニュアル第5章）。</p>'
       . '<p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn sm" href="' . h(ks_u('csv', array('t' => 'rrs_bulk', 'id' => $id))) . '">一括申請用 CSV（Shift_JIS）</a><a class="btn gray sm" href="' . h(ks_u('csv', array('t' => 'rrs_list', 'id' => $id))) . '">項目と値の一覧 CSV（Excel で読む用）</a><a class="btn gray sm" target="_blank" href="' . h(ks_u('print', array('f' => 'rrs', 'id' => $id))) . '">印刷</a></p>';
    if ($miss) { echo '<div class="err">入れるべきなのに空の欄が ' . count($miss) . ' 個あります（下の表で色の付いた行）：' . h(implode('、', array_slice(array_map(fn($r) => $r['group'] . '「' . $r['label'] . '」', $miss), 0, 8))) . (count($miss) > 8 ? ' ほか' : '') . '</div>'; }
    if (ks_simple_route($p)) echo '<div class="info">着工日が平成18年9月1日以降なので、報告する事項は第4条の2第2項第1号〜第4号に限られます。材料ごとの欄は空にしています。</div>';
    echo '<div class="scroll-x"><table><tr><th class="n">項番</th><th>区分</th><th>項目</th><th>入れる値</th><th>台帳の場所</th></tr>';
    foreach ($rows as $r) {
        if ($r['group'] === 'その他') continue;
        $show = $r['show'] !== $r['value'] && $r['show'] !== '' ? h($r['show']) . ($r['value'] !== '' ? '<br><span class="mut">CSV：' . h($r['value']) . '</span>' : '') : h($r['value']);
        echo '<tr' . ($r['need'] && $r['value'] === '' ? ' class="miss"' : '') . '><td class="n">' . $r['no'] . '</td><td class="mut">' . h($r['group']) . '</td><td>' . h($r['label']) . '</td><td class="v">' . ($r['value'] === '' && $r['show'] === '' ? ($r['need'] ? '<span class="lv none">未入力</span>' : '') : $show) . '</td><td class="mut">' . h($r['src']) . '</td></tr>';
    }
    echo '</table></div><p class="mut">項番 ' . (count($rows) - 4) . '〜' . count($rows) . ' は仕様で決まった空の欄です（表には出していません）。材料の欄は、部位・建材の記録を報告システムの17の種類ごとにまとめたものです（1つでも「有」なら有、無ければ「みなし」があればみなし、全部「無」なら無）。</p></div>';
    ks_foot();
}

/* ----- 期限の一覧 ----- */
function ks_page_due(): void
{
    $due = ks_due_all();
    ks_head('期限の一覧｜' . KS_NAME); ks_top('due');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">期限の一覧</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(ks_u('csv', array('t' => 'due'))) . '">CSV</a></div>'
       . '<p class="mut" style="margin-top:6px">' . h(ks_org()['org_name']) . '・' . h(ks_today()) . ' 現在。完了でない工事の、済みの日が入っていないものです。「近い」は ' . ks_soon_days() . '日以内（設定）。着工日・作業の開始日から逆算した目安です。</p>';
    if (!$due) echo '<p class="mut">ありません。</p>';
    else {
        echo '<div class="scroll-x"><table><tr><th>期限の目安</th><th>すること</th><th>誰が</th><th>工事</th><th>根拠</th></tr>';
        foreach ($due as $d) echo '<tr><td>' . ks_lv($d['lv'], $d['date']) . '</td><td>' . h($d['what']) . '<br><span class="mut">' . h($d['note']) . '</span></td><td>' . h($d['who']) . '</td><td><a href="' . h(ks_u('project', array('id' => $d['p']['id']))) . '">' . h($d['p']['name']) . '</a></td><td class="mut">' . h($d['basis']) . '</td></tr>';
        echo '</table></div>';
    }
    echo '</div><div class="card"><h2>記録の保存の期限</h2><div class="scroll-x"><table><tr><th>工事</th><th>石綿則（調査終了日から3年）</th><th>大防法（工事終了日から3年）</th></tr>';
    foreach (ks_projects() as $p) { $s = ks_survey((int)$p['id']); echo '<tr><td><a href="' . h(ks_u('project', array('id' => $p['id']))) . '">' . h($p['name']) . '</a></td><td>' . h(ks_add_years((string)$s['finished_on'], KS_KEEP_YEARS) ?: '（調査終了日が無い）') . '</td><td>' . h(ks_add_years((string)$p['end_on'], KS_KEEP_YEARS) ?: '（工事の終わりの日が無い）') . '</td></tr>'; }
    echo '</table></div></div>';
    ks_foot();
}

/* ----- CSV ----- */
function ks_csv_out(string $name, bool $bom = true): mixed
{
    header('Content-Type: text/csv; charset=' . ($bom ? 'utf-8' : 'Shift_JIS')); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); if ($bom) fwrite($o, "\xEF\xBB\xBF"); return $o;
}
/** 一括申請用 CSV の中身（Shift_JIS・CRLF・見出しなし）。 */
function ks_rrs_bulk_bytes(array $pids): string
{
    $lines = array(); foreach ($pids as $pid) $lines[] = ks_rrs_line(ks_rrs_for((int)$pid));
    return mb_convert_encoding(implode("\r\n", $lines) . "\r\n", 'SJIS-win', 'UTF-8');
}
function ks_page_csv(): void
{
    $t = (string)($_GET['t'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    if ($t === 'rrs_bulk') {
        $pids = $id ? (ks_project($id) ? array($id) : array()) : array_map(fn($p) => (int)$p['id'], array_values(array_filter(ks_projects(true), fn($p) => ks_report_need($p)['need'] === true && $p['reported_on'] === '')));
        if (!$pids) { ks_404('報告が要る工事（報告した日が入っていないもの）がありません'); return; }
        header('Content-Type: text/csv; charset=Shift_JIS'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('一括申請_' . date('Ymd') . '.csv'));
        echo ks_rrs_bulk_bytes($pids); return;
    }
    if ($t === 'rrs_list') {
        $p = ks_project($id); if (!$p) { ks_404(); return; }
        $o = ks_csv_out('報告システムに入れる値_' . $p['name']); fputcsv($o, array('項番', '区分', '項目', '入れる値', '読みやすい値', '入れるべき欄で空', '台帳の場所'));
        foreach (ks_rrs_for($id) as $r) fputcsv($o, array($r['no'], $r['group'], $r['label'], $r['value'], $r['show'], $r['need'] && $r['value'] === '' ? '空' : '', $r['src']));
        fclose($o); return;
    }
    if ($t === 'materials') {
        $p = ks_project($id); if (!$p) { ks_404(); return; }
        $sp = ks_cols('material'); $o = ks_csv_out('部位と建材_' . $p['name']); fputcsv($o, array_merge(array('工事'), array_column($sp, 'l'), array('届出対象の材料')));
        foreach (ks_materials($id) as $m) fputcsv($o, array_merge(array($p['name']), array_map(fn($f) => match ($f['t'] ?? '') { 'select' => (string)($f['o'][$m[$f['k']]] ?? $m[$f['k']]), 'check' => (int)$m[$f['k']] ? '○' : '', default => (string)$m[$f['k']] }, $sp), array(!empty(ks_material_kinds()[$m['kind']]['todokede']) ? '○' : '')));
        fclose($o); return;
    }
    if ($t === 'projects') {
        $o = ks_csv_out('工事'); fputcsv($o, array('ID', '工事の名称', '種類', '対象', '状態', '場所', '着工', '終わり', '床面積', '請負代金', '新築の着工日', '報告（目安）', '報告した日', '建リ法（目安）', '有', 'みなし', '無', '未定', '調査終了日', '調査者'));
        foreach (ks_projects() as $p) { $su = ks_summary($p); fputcsv($o, array($p['id'], $p['name'], $p['work_kind'], $p['target'], $p['status'], $p['place_addr1'] . $p['place_addr2'], $p['start_on'], $p['end_on'], $p['demo_area'], $p['amount'], $p['built_on'], ks_need_word($su['report']['need']), $p['reported_on'], ks_need_word($su['recycle']['need']), $su['cnt']['01'], $su['cnt']['02'], $su['cnt']['03'], $su['cnt'][''], $su['s']['finished_on'], $su['s']['surveyor_name'])); }
        fclose($o); return;
    }
    if ($t === 'due') {
        $o = ks_csv_out('期限の一覧'); fputcsv($o, array('期限の目安', '残りの日数', 'すること', '誰が', '工事', '根拠', 'メモ'));
        foreach (ks_due_all() as $d) fputcsv($o, array($d['date'], $d['date'] !== '' ? (string)ks_days(ks_today(), $d['date']) : '', $d['what'], $d['who'], $d['p']['name'], $d['basis'], $d['note']));
        fclose($o); return;
    }
    ks_404();
}
function ks_need_word(?bool $n): string { return $n === true ? '要る' : ($n === false ? '当たらない' : '未定'); }

/* ================= AI（MCP）の窓口（読むだけ） ================= */
function ks_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KS_API_TOKEN;
    if ($tok === '' || KS_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KS_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = ks_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KSEKIMEN_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = ks_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
function ks_mcp_cmd(string $cmd, array $a): array
{
    $note = '報告・届出の要否と期限は、入れた値と条文の数から出した目安。最終判断は調査者と元請。石綿の有無はシステムが判定したものではなく、調査者の判断の記録。報告システムへの送信はしていない。';
    $brief = fn(array $su) => array('id' => (int)$su['p']['id'], 'name' => $su['p']['name'], 'kind' => $su['p']['target'] . 'の' . $su['p']['work_kind'], 'status' => $su['p']['status'], 'place' => $su['p']['place_addr1'] . $su['p']['place_addr2'], 'start_on' => $su['p']['start_on'] ?: null, 'end_on' => $su['p']['end_on'] ?: null,
        'report_guide' => ks_need_word($su['report']['need']), 'reported_on' => $su['p']['reported_on'] ?: null, 'recycle_guide' => ks_need_word($su['recycle']['need']),
        'materials' => array('asbestos' => $su['cnt']['01'], 'deemed' => $su['cnt']['02'], 'none' => $su['cnt']['03'], 'pending' => $su['cnt']['']), 'checks' => count($su['checks']));
    if ($cmd === 'projects') return array('projects' => array_map(fn($p) => $brief(ks_summary($p)), ks_projects()), 'note' => $note);
    if ($cmd === 'project') {
        $p = ks_project((int)($a['id'] ?? 0)); if (!$p) return array('_error' => '工事が見つかりません', '_code' => 404);
        $su = ks_summary($p); $s = $su['s'];
        return $brief($su) + array('overview' => $p['overview'], 'demo_area_m2' => $p['demo_area'], 'amount_yen' => $p['amount'], 'built_on' => $p['built_on'] ?: null, 'simple_route_post_2006' => ks_simple_route($p),
            'report' => $su['report'], 'recycle' => $su['recycle'], 'todokede_materials' => array_map(fn($m) => $m['part'], ks_todokede_materials($su['m'])),
            'survey' => array('method' => ks_survey_methods()[$s['method']] ?? null, 'finished_on' => $s['finished_on'] ?: null, 'surveyor' => $s['surveyor_name'] ?: null, 'surveyor_class' => array_values(array_map(fn($c) => ks_surveyor_classes()[$c] ?? $c, array_filter(explode(' ', (string)$s['surveyor_class'])))), 'analysis' => (bool)(int)$s['analysis_done'], 'hard_to_see' => $s['hard_to_see'] ?: null),
            'checks_list' => $su['checks'], 'deadlines' => array_map(fn($d) => array('what' => $d['what'], 'date' => $d['date'] ?: null, 'who' => $d['who'], 'done' => $d['done'] ?: null, 'basis' => $d['basis']), $su['deadlines']), 'note' => $note);
    }
    if ($cmd === 'materials') {
        $p = ks_project((int)($a['project_id'] ?? 0)); if (!$p) return array('_error' => '工事が見つかりません', '_code' => 404);
        return array('project' => $p['name'], 'materials' => array_map(fn($m) => array('id' => (int)$m['id'], 'part' => $m['part'], 'kind' => ks_material_kinds()[$m['kind']]['name'] ?? $m['kind'], 'name' => $m['name'] ?: null, 'level_common_name' => $m['level'] ? 'レベル' . $m['level'] : null,
            'result' => array('01' => '有', '02' => 'みなし', '03' => '無')[$m['result']] ?? '未定', 'bases' => array_values(array_filter(array_map(fn($k, $t) => (int)$m[$k] ? $t : null, array_keys(ks_bases()), ks_bases()))), 'analyzed' => (bool)(int)$m['analyzed'], 'analysis_lab' => $m['analysis_lab'] ?: null,
            'todokede_material' => !empty(ks_material_kinds()[$m['kind']]['todokede']), 'photo' => $m['photo'] !== ''), ks_materials((int)$p['id'])), 'note' => $note);
    }
    if ($cmd === 'due') return array('today' => ks_today(), 'soon_days' => ks_soon_days(), 'items' => array_map(fn($d) => array('date' => $d['date'] ?: null, 'days_left' => $d['date'] ? ks_days(ks_today(), $d['date']) : null, 'what' => $d['what'], 'who' => $d['who'], 'project' => $d['p']['name'], 'project_id' => (int)$d['p']['id'], 'basis' => $d['basis']), ks_due_all()), 'note' => $note);
    if ($cmd === 'report_values') {
        $p = ks_project((int)($a['project_id'] ?? 0)); if (!$p) return array('_error' => '工事が見つかりません', '_code' => 404);
        $rows = ks_rrs_for((int)$p['id']);
        return array('project' => $p['name'], 'missing' => array_map(fn($r) => $r['group'] . '：' . $r['label'], ks_rrs_missing($rows)), 'values' => array_values(array_map(fn($r) => array('no' => $r['no'], 'group' => $r['group'], 'item' => $r['label'], 'value' => $r['show']), array_filter($rows, fn($r) => $r['value'] !== '' || $r['need']))), 'note' => $note . ' 値は報告システムの一括申請用 CSV（2026年1月5日版）の項目の並び。');
    }
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function ks_demo_seed(PDO $db): void
{
    $f = KS_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require_once $f; ks_demo_seed_run($db); }
}
