<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。規模の判定（報告・建設リサイクル法）・期限・記録の点検・報告システムの一括申請 CSV の項目数と値・デモの見本・MCP を確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$dir = $root . '/outputs/test_logic';
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KS_DATA_DIR', $dir);
define('KS_PASS', 'x');
require $root . '/public/ksekimen.php';
require $root . '/demo/demo_seed/seed.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
/** 判定に使う工事の形（全部の列を空で埋める）。 */
function P(array $v): array { $p = array('id' => 0); foreach (array_merge(ks_cols('project'), ks_cols('recycle')) as $f) $p[$f['k']] = ($f['t'] ?? '') === 'num' ? null : (($f['t'] ?? '') === 'check' ? 0 : ''); return array_merge($p, array('target' => '建築物', 'work_kind' => '解体', 'tokutei_use' => '有'), $v); }

echo "■ 小さな部品\n";
ok('日付 令和9年1月18日', ks_date('令和9年1月18日'), '2027-01-18');
ok('日付 平成18年9月1日', ks_date('平成18年9月1日'), '2006-09-01');
ok('日付 昭和53年5月10日', ks_date('昭和53年5月10日'), '1978-05-10');
ok('日付 無い日', ks_date('2026-02-30'), '');
ok('和暦 2006-09-01', ks_wareki('2006-09-01'), '平成18年9月1日');
ok('3年後 2026-12-10', ks_add_years('2026-12-10', 3), '2029-12-10');
ok('3年後 2024-02-29 → 2027-02-28', ks_add_years('2024-02-29', 3), '2027-02-28');
ok('7日前 2027-01-18', ks_add_days('2027-01-18', -7), '2027-01-11');
ok('14日前 2027-01-20', ks_add_days('2027-01-20', -14), '2027-01-06');
ok('数 1,000,000円', ks_num('1,000,000円'), 1000000.0);
ok('数 全角 ８０', ks_num('８０'), 80.0);
ok('労働保険番号 14桁', ks_labor_parts('23-1-01-123456-000'), array('23', '1', '01', '123456', '000'));
ok('労働保険番号 13桁は形が違う', ks_labor_ok('23101123456'), false);
ok('郵便番号', ks_rrs_zip('460-0001'), array('460', '0001'));
ok('全角にする', ks_rrs_zen('A-1 ｶﾅ'), 'Ａ－１　カナ');
ok('区切りの , と改行', ks_rrs_clean("1行目,続き\n2行目", true), '1行目，続きCRLF2行目');

echo "■ 報告の規模（石綿則第4条の2・大防則第16条の11）\n";
ok('建築物の解体 80㎡ は要る（以上）', ks_report_need(P(array('demo_area' => 80.0)))['need'], true);
ok('建築物の解体 79.99㎡ は当たらない', ks_report_need(P(array('demo_area' => 79.99)))['need'], false);
ok('建築物の解体 床面積なしは未定', ks_report_need(P(array()))['need'], null);
ok('建築物の解体は請負代金では決めない（1億円でも床面積が無ければ未定）', ks_report_need(P(array('amount' => 100000000.0)))['need'], null);
ok('建築物の改修 100万円 は要る（以上）', ks_report_need(P(array('work_kind' => '改修', 'amount' => 1000000.0)))['need'], true);
ok('建築物の改修 999,999円 は当たらない', ks_report_need(P(array('work_kind' => '改修', 'amount' => 999999.0)))['need'], false);
ok('建築物の改修 床面積が大きくても金額で決める', ks_report_need(P(array('work_kind' => '改修', 'demo_area' => 500.0, 'amount' => 500000.0)))['need'], false);
ok('工作物で告示の工作物に印が無ければ当たらない', ks_report_need(P(array('target' => '工作物', 'amount' => 5000000.0)))['need'], false);
ok('工作物（煙突）100万円 は要る', ks_report_need(P(array('target' => '工作物', 'k_entotsu' => 1, 'amount' => 1000000.0)))['need'], true);
ok('工作物（煙突）の解体も金額で決める', ks_report_need(P(array('target' => '工作物', 'k_entotsu' => 1, 'work_kind' => '解体', 'amount' => 990000.0)))['need'], false);

echo "■ 平成18年9月1日以降の着工（石綿則第3条第3項第3号）\n";
ok('2006-09-01 は当たる', ks_simple_route(P(array('built_on' => '2006-09-01'))), true);
ok('2006-08-31 は当たらない', ks_simple_route(P(array('built_on' => '2006-08-31'))), false);
ok('着工日が分からないときは当たらない', ks_simple_route(P(array('built_on' => '2010-01-01', 'built_unknown' => 1))), false);
ok('着工日が空なら当たらない', ks_simple_route(P(array())), false);

echo "■ 建設リサイクル法（法第9条・施行令第2条）\n";
ok('建築物の解体 80㎡ は対象', ks_recycle_need(P(array('demo_area' => 80.0)))['need'], true);
ok('建築物の解体 79㎡ は当たらない', ks_recycle_need(P(array('demo_area' => 79.0)))['need'], false);
ok('建築物の改修 1億円 は対象', ks_recycle_need(P(array('work_kind' => '改修', 'amount' => 100000000.0)))['need'], true);
ok('建築物の改修 9,999万円 は当たらない', ks_recycle_need(P(array('work_kind' => '改修', 'amount' => 99990000.0)))['need'], false);
ok('工作物 500万円 は対象', ks_recycle_need(P(array('target' => '工作物', 'amount' => 5000000.0)))['need'], true);
ok('工作物 499万円 は当たらない', ks_recycle_need(P(array('target' => '工作物', 'amount' => 4990000.0)))['need'], false);
ok('特定建設資材を用いていなければ当たらない', ks_recycle_need(P(array('demo_area' => 500.0, 'tokutei_use' => '無')))['need'], false);
ok('特定建設資材が未確認なら、規模に当たっても未定', ks_recycle_need(P(array('demo_area' => 500.0, 'tokutei_use' => '')))['need'], null);

echo "■ 期限の目安\n";
$mats = array(array('kind' => 'fukitsuke', 'result' => '01', 'part' => '梁'), array('kind' => 'sekko', 'result' => '03', 'part' => '壁'));
$sv = array('finished_on' => '2026-12-10');
$dl = ks_deadlines(P(array('work_kind' => '改修', 'amount' => 4800000.0, 'start_on' => '2027-01-12', 'asb_start_on' => '2027-01-14', 'end_on' => '2027-02-10')), $sv, $mats);
$by = array(); foreach ($dl as $d) $by[$d['kind']][] = $d;
ok('報告：工事の開始日まで（あらかじめ）', $by['report'][0]['date'], '2027-01-12');
ok('説明：作業が工事開始から14日以内なので作業開始の14日前', $by['explain'][0]['date'], '2026-12-31');
ok('届出対象特定工事の届出：作業開始の14日前', $by['todokede'][0]['date'], '2026-12-31');
ok('計画の届出（吹付け）：14日前', $by['keikaku'][0]['date'], '2026-12-31');
ok('計画の届出は第5号の2', $by['keikaku'][0]['basis'], '安衛法第88条第3項・安衛則第90条第5号の2');
ok('建リ法は改修1億円未満なので出さない', isset($by['recycle']), false);
ok('記録の保存（石綿則）：調査終了日から3年', $by['keep'][0]['date'], '2029-12-10');
ok('記録の保存（大防法）：工事終了日から3年', $by['keep'][1]['date'], '2030-02-10');
$dl = ks_deadlines(P(array('demo_area' => 112.4, 'start_on' => '2027-01-18', 'asb_start_on' => '2027-02-10', 'end_on' => '2027-02-26')), $sv, array(array('kind' => 'yane_slate', 'result' => '02', 'part' => '屋根')));
$by = array(); foreach ($dl as $d) $by[$d['kind']][] = $d;
ok('建リ法：着手の7日前', $by['recycle'][0]['date'], '2027-01-11');
ok('説明：届出対象が無ければ工事の開始日まで', $by['explain'][0]['date'], '2027-01-18');
ok('屋根用化粧スレートは届出対象ではない', isset($by['todokede']), false);
$kd = fn(array $l, string $k) => array_values(array_filter($l, fn($d) => $d['kind'] === $k));
ok('保温材は「確かめる」（第5号の3）', $kd(ks_deadlines(P(array('demo_area' => 100.0, 'start_on' => '2027-03-01')), $sv, array(array('kind' => 'hoon', 'result' => '01', 'part' => '配管'))), 'keikaku')[0]['what'], '計画の届出（労基署）に当たるか確かめる');
ok('作業の開始日が空なら工事の開始日から数える', $kd(ks_deadlines(P(array('demo_area' => 100.0, 'start_on' => '2027-03-01')), $sv, array(array('kind' => 'fukitsuke', 'result' => '02', 'part' => '梁'))), 'todokede')[0]['date'], '2027-02-15');
ok('80㎡未満の解体では報告の期限を出さない', count(array_filter(ks_deadlines(P(array('demo_area' => 24.0, 'start_on' => '2027-01-08')), $sv, array()), fn($d) => $d['kind'] === 'report')), 0);
ok('届出対象の材料：吹付け材・保温材・煙突断熱材・屋根用折版断熱材・耐火被覆材', array_keys(array_filter(ks_material_kinds(), fn($k) => $k['todokede'])), array('fukitsuke', 'hoon', 'entotsu', 'oriban', 'taika'));
ok('「無」は届出対象にしない', count(ks_todokede_materials(array(array('kind' => 'fukitsuke', 'result' => '03')))), 0);

echo "■ 記録の点検\n";
$s0 = ks_survey(0); $s0['finished_on'] = '2026-12-10'; $s0['surveyor_name'] = '試験 一郎'; $s0['surveyor_class'] = '03'; $s0['surveyor_cert'] = 'x';
$c = ks_checks(P(array('demo_area' => 100.0)), $s0, array(array('kind' => 'sekko', 'result' => '03', 'part' => '壁', 'work_method' => '', 'analyzed' => 0, 'analysis_lab' => '', 'visual_hard' => 0) + array_fill_keys(array_keys(ks_bases()), 0)), array());
ok('一戸建て等の調査者で一戸建てでない', (bool)array_filter($c, fn($x) => str_contains($x, '一戸建て等石綿含有建材調査者')), true);
ok('「無」の根拠が無い', (bool)array_filter($c, fn($x) => str_contains($x, '根拠に印がありません')), true);
ok('報告が要るのに労働保険番号が無い', (bool)array_filter($c, fn($x) => str_contains($x, '労働保険番号が入っていません')), true);
$c = ks_checks(P(array('demo_area' => 100.0, 'kodate' => 1, 'labor_none' => 1)), $s0, array(), array());
ok('一戸建てなら一戸建て等の調査者でよい', (bool)array_filter($c, fn($x) => str_contains($x, '一戸建て等石綿含有建材調査者')), false);
ok('材料の記録が無い', (bool)array_filter($c, fn($x) => str_contains($x, '部位・建材の記録がありません')), true);
$s1 = $s0; $s1['method'] = 'date';
ok('着工日の方法なのに着工日が古い', (bool)array_filter(ks_checks(P(array('built_on' => '2000-01-01', 'labor_none' => 1)), $s1, array(), array()), fn($x) => str_contains($x, '平成18年9月1日以降のときだけ')), true);
ok('着工日の方法で着工日が新しければ調査者の点検をしない', ks_checks(P(array('built_on' => '2010-01-01', 'labor_none' => 1)), $s1 + array(), array(), array()), array());

$late = fn(string $start) => (bool)array_filter(ks_checks(P(array('demo_area' => 100.0, 'labor_none' => 1, 'start_on' => $start)), $s0, array(), array()), fn($x) => str_contains($x, '報告した日が入っていません'));
ok('報告の条の施行（令和4年4月1日）の日に始めた工事は、報告が無ければ点検に出す', $late('2022-04-01'), true);
ok('令和4年4月1日から令和5年9月30日に始めた工事も点検に出す（附則第2条第4項）', $late('2023-06-01'), true);
ok('令和4年3月31日までに始めた工事には報告の条が適用されない（附則第2条第4項）', $late('2022-03-31'), false);

echo "■ デモの見本\n";
ks_db();   // データベースを作る（デモではないので見本は入らない）
ks_demo_seed_run(ks_db());
$ps = ks_all('SELECT * FROM projects ORDER BY id');
ok('工事が5件', count($ps), 5);
$need = array_map(fn($p) => ks_report_need($p)['need'], $ps);
ok('報告：住宅解体・ビル改修・倉庫解体は要る、店舗改修・物置は当たらない', $need, array(true, true, false, true, false));
ok('建リ法：住宅解体と倉庫解体だけ対象', array_map(fn($p) => ks_recycle_need($p)['need'], $ps), array(true, false, false, true, false));
ok('倉庫は平成18年9月1日以降の着工', ks_simple_route($ps[3]), true);
ok('ビル改修は届出対象の材料（吹付け材）', array_column(ks_todokede_materials(ks_materials((int)$ps[1]['id'])), 'kind'), array('fukitsuke'));
ok('店舗は調査中の材料が残っている', (bool)array_filter(ks_summary($ps[2])['checks'], fn($x) => str_contains($x, '決まっていない材料')), true);
ok('物置はみなしあり', ks_summary($ps[4])['cnt']['02'], 1);
ok('見本の写真（イラスト）が4枚', count(array_filter(ks_all('SELECT photo FROM materials'), fn($r) => $r['photo'] !== '' && is_file(KS_DATA_DIR . '/photos/' . $r['photo']))), 4);
ok('住宅解体の点検は0件（記録がそろっている）', ks_summary($ps[0])['checks'], array());

echo "■ 報告システムの一括申請 CSV（2026年1月5日版の仕様：申請301項目＋請負事業者19項目×数＋空5項目）\n";
$org = ks_org();
foreach ($ps as $i => $p) {
    $rows = ks_rrs_rows($org, $p, ks_survey((int)$p['id']), ks_materials((int)$p['id']), ks_contractors((int)$p['id']));
    $cn = count(ks_contractors((int)$p['id']));
    ok('工事' . ($i + 1) . '：項目の数 ' . (301 + 19 * $cn + 5), count($rows), ks_rrs_expected_count($cn));
    ok('工事' . ($i + 1) . '：区切りの , の数', substr_count(ks_rrs_line($rows), ','), ks_rrs_expected_count($cn) - 1);
}
$rows = ks_rrs_rows($org, $ps[0], ks_survey((int)$ps[0]['id']), ks_materials((int)$ps[0]['id']), array());
$v = fn(int $no) => $rows[$no - 1]['value'];
ok('項番1 シート名', $v(1), '（仮称）くらげ町二丁目 木造住宅解体工事（架空）');
ok('項番3・4 申請区分（両方）', array($v(3), $v(4)), array('1', '1'));
ok('項番22〜26 労働保険番号', array($v(22), $v(23), $v(24), $v(25), $v(26)), array('23', '1', '01', '900001', '000'));
ok('項番33 工事の概要の改行は CRLF の文字（半角）', str_contains($v(33), 'CRLF') && !str_contains($v(33), 'ＣＲＬＦ'), true);
ok('項番34 着工日', $v(34), '1978/05/10');
ok('項番36 耐火（その他）・項番37 構造（木造）', array($v(36), $v(37)), array('03', '01'));
ok('項番59 床面積（整数）', $v(59), '112');
ok('項番62・63 解体では請負金額を空', array($v(62), $v(63)), array('', ''));
ok('項番67 平成18年より前は空', $v(67), '');
ok('項番70 調査者の区分', $v(70), '01');
$k = array_keys(ks_material_kinds());
$start = fn(string $kind) => 76 + 14 * min(5, array_search($kind, $k, true)) + 13 * max(0, array_search($kind, $k, true) - 5);
ok('屋根用化粧スレートの項番は185', $start('yane_slate'), 185);
ok('ビニル床タイルの項番は237', $start('vinyl'), 237);
ok('項番185 屋根用化粧スレート＝みなし（02）', $v(185), '02');
ok('項番237 ビニル床タイル＝有（01）', $v(237), '01');
ok('項番250 窯業系サイディング＝無（03）', $v(250), '03');
ok('項番253 サイディングの根拠＝分析', $v(253), '○');
ok('項番263 石膏ボード＝無・項番264 目視・265 設計図書', array($v(263), $v(264), $v(265)), array('03', '○', '○'));
ok('項番76 吹付け材（記録なし）は空', $v(76), '');
ok('項番243 ビニル床タイルの切断等＝無（02）', $v(243), '02');
ok('項番246 ビニル床タイルの湿潤化', $v(246), '○');
$r2 = ks_rrs_rows($org, $ps[1], ks_survey((int)$ps[1]['id']), ks_materials((int)$ps[1]['id']), ks_contractors((int)$ps[1]['id']));
$v2 = fn(int $no) => $r2[$no - 1]['value'];
ok('改修：項番59 床面積は空', $v2(59), '');
ok('改修：項番62・63 請負金額 480万 → 0億・480万', array($v2(62), $v2(63)), array('0', '480'));
ok('改修：項番70 区分（一般と特定）', $v2(70), '01 02');
ok('改修：項番76 吹付け材＝有・項番82 作業の種類＝除去・項番83 切断等＝有・項番84 負圧隔離', array($v2(76), $v2(82), $v2(83), $v2(84)), array('01', '01', '01', '○'));
ok('改修：調査中の材料（その他）は空（未定）', $v2(289), '');
ok('改修：項番2 請負事業者数', $v2(2), '1');
ok('改修：項番302 請負事業者の名称', $v2(302), 'なみ設備工業株式会社（架空）');
ok('改修：項番320 請負事業者の石綿作業主任者', $v2(320), '小波 守（架空）');
ok('改修：最後の5つは空', array_slice(array_column($r2, 'value'), -5), array('', '', '', '', ''));
$r4 = ks_rrs_rows($org, $ps[3], ks_survey((int)$ps[3]['id']), ks_materials((int)$ps[3]['id']), array());
ok('倉庫（平成18年以降）：項番67 = 01', $r4[66]['value'], '01');
ok('倉庫：材料と調査者の欄は空', array($r4[67]['value'], $r4[75]['value']), array('', ''));
ok('倉庫：入れるべき空欄なし', array_map(fn($r) => $r['label'], ks_rrs_missing($r4)), array());
$r5 = ks_rrs_rows($org, $ps[4], ks_survey((int)$ps[4]['id']), ks_materials((int)$ps[4]['id']), array());
ok('物置：労働保険番号なし（項番27=1）', $r5[26]['value'], '1');
$r2027 = ks_rrs_rows($org, $ps[0], ks_survey((int)$ps[0]['id']), ks_materials((int)$ps[0]['id']), array(), '2027');
ok('2027年1月下旬版：項番3・4 は空', array($r2027[2]['value'], $r2027[3]['value']), array('', ''));
$bytes = ks_rrs_bulk_bytes(array((int)$ps[0]['id'], (int)$ps[1]['id']));
ok('CSV は Shift_JIS（UTF-8 ではない）', mb_check_encoding($bytes, 'UTF-8'), false);
ok('CSV は Shift_JIS として読める', mb_check_encoding($bytes, 'SJIS-win'), true);
ok('CSV は2行・CRLF', substr_count($bytes, "\r\n"), 2);
ok('CSV に BOM が無い', substr($bytes, 0, 3) !== "\xEF\xBB\xBF", true);
ok('CSV を戻すと項番1が工事名', explode(',', mb_convert_encoding($bytes, 'UTF-8', 'SJIS-win'))[0], '（仮称）くらげ町二丁目 木造住宅解体工事（架空）');
file_put_contents($dir . '/一括申請_試験.csv', $bytes);

echo "■ MCP（読むだけ）\n";
$r = ks_mcp_cmd('projects', array());
ok('工事の一覧 5件', count($r['projects']), 5);
ok('目安の但し書き', str_contains($r['note'], '最終判断は調査者と元請'), true);
$r = ks_mcp_cmd('project', array('id' => (int)$ps[1]['id']));
ok('工事：届出対象の材料', $r['todokede_materials'], array('3階 機械室 梁'));
ok('工事：報告済み', $r['reported_on'] !== null, true);
ok('材料', count(ks_mcp_cmd('materials', array('project_id' => (int)$ps[0]['id']))['materials']), 5);
ok('報告の値：空欄', ks_mcp_cmd('report_values', array('project_id' => (int)$ps[3]['id']))['missing'], array());
ok('知らない cmd', ks_mcp_cmd('delete', array())['_code'], 400);
ok('期限', is_array(ks_mcp_cmd('due', array())['items']), true);

echo "■ 印刷（出力に条文の事項が入っているか）\n";
ob_start(); $_GET = array('f' => 'sign', 'id' => (string)$ps[1]['id']); ks_page_print(); $html = ob_get_clean();
ok('掲示：調査終了日', str_contains($html, '調査終了日'), true);
ok('掲示：特定建築材料の種類（吹付け材）', str_contains($html, '吹付け材'), true);
ok('掲示：元請業者の名称', str_contains($html, 'くらげ解体工業株式会社（デモ・架空）'), true);
ok('掲示：A3', str_contains($html, 'size:A3 landscape'), true);
ob_start(); $_GET = array('f' => 'record', 'id' => (string)$ps[0]['id']); ks_page_print(); $html = ob_get_clean();
foreach (array('事業者の名称・住所・電話', '作業場所の住所', '調査終了日', '新築工事の着工日', '構造', '目視で確かめられなかった材料の有無と場所', '事前調査を行った者', '証明する書類の写し', '分析調査', '無と判断した根拠') as $w) ok('記録：' . $w, str_contains($html, $w), true);
ob_start(); $_GET = array('f' => 'recycle', 'id' => (string)$ps[0]['id']); ks_page_print(); $html = ob_get_clean();
ok('建リ法の一覧：分別解体等の計画', str_contains($html, '分別解体等の計画'), true);
ok('建リ法の一覧：説明を受けた年月日', str_contains($html, '説明（法第12条第1項）を受けた年月日'), true);

echo "■ 調べ終わっていないうちは「ありませんでした」と書かない（説明の書面・掲示・記録）\n";
$pid = ks_insert('projects', array('name' => '結果の文の試験', 'work_kind' => '改修', 'target' => '建築物', 'amount' => 2000000, 'start_on' => '2027-02-01', 'client_name' => '発注'));
ks_insert('surveys', array('project_id' => $pid, 'method' => 'full', 'finished_on' => '2027-01-10'));
$form = function (string $f) use ($pid): string { ob_start(); $_GET = array('f' => $f, 'id' => (string)$pid); ks_page_print(); return strip_tags((string)ob_get_clean()); };
$sv = fn(array $v) => array_map(fn($k) => ks_exec('UPDATE surveys SET ' . $k . ' = ? WHERE project_id = ?', array($v[$k], $pid)), array_keys($v));
$none = fn() => array(str_contains($form('setsumei'), 'ありませんでした'), str_contains($form('sign'), 'ありませんでした'));
$open = fn() => array(str_contains($form('setsumei'), '調査が終わっていません'), str_contains($form('sign'), '調査が終わっていません'));
ok('材料が0件：書かない', array($none(), $open()), array(array(false, false), array(true, true)));
$m1 = ks_insert('materials', array('project_id' => $pid, 'part' => '天井', 'kind' => 'keical', 'result' => '03', 'b_doc' => 1));
$m2 = ks_insert('materials', array('project_id' => $pid, 'part' => '床', 'kind' => 'vinyl', 'result' => ''));
ok('「無」と未定（調査中）：書かない', array($none(), $open()), array(array(false, false), array(true, true)));
ks_update('materials', $m2, array('analyzed' => 1, 'sample_no' => 'A-1'));
ok('分析待ち（試料を出して有無は空）：書かない', array($none(), $open()), array(array(false, false), array(true, true)));
ok('分析待ち：材料の表は「調査中」', str_contains($form('sign'), '調査中'), true);
ks_update('materials', $m2, array('result' => '02', 'analyzed' => 0));
ok('みなし：書かない・特定工事と書く', array($none(), str_contains($form('setsumei'), '特定工事に当たります'), str_contains($form('sign'), '含むとみなす'), $open()), array(array(false, false), true, true, array(false, false)));
ks_update('materials', $m1, array('result' => ''));
ok('みなしと未定：両方を書く', array($none(), str_contains($form('setsumei'), '特定工事に当たります'), $open()), array(array(false, false), true, array(true, true)));
ks_update('materials', $m1, array('result' => '03')); ks_update('materials', $m2, array('result' => '01'));
ok('有：書かない', $none(), array(false, false));
ks_update('materials', $m2, array('result' => '03', 'b_visual' => 1));
ok('全部「無」：書く', array($none(), $open()), array(array(true, true), array(false, false)));
ok('全部「無」：目視の欄は「なし」', str_contains($form('record'), '場所なし'), true);
ks_update('materials', $m2, array('visual_hard' => 1));
ok('目視で確かめられなかった印：後で調べると添える', array(str_contains($form('setsumei'), '見られるようになったとき'), str_contains($form('sign'), '見られるようになったとき'), str_contains($form('record'), '印を付けた材料：床')), array(true, true, true));
ks_update('materials', $m2, array('visual_hard' => 0)); $sv(array('finished_on' => ''));
ok('調査終了日が無い：書かない', array($none(), $open()), array(array(false, false), array(true, true)));
ok('調査終了日が無い：記録の目視の欄を「なし」と言い切らない', str_contains($form('record'), '記入なし'), true);
ks_exec('DELETE FROM materials WHERE project_id = ?', array($pid)); $sv(array('finished_on' => '2027-01-10', 'method' => 'prior'));
ok('前の調査の記録による・記録の名前が空：終わっていない', array($none(), $open()), array(array(false, false), array(true, true)));
$sv(array('prior_record' => '2025年の調査の記録'));
ok('前の調査の記録による：その記録のとおりと書く', array($none(), str_contains($form('setsumei'), 'その記録のとおり'), str_contains($form('sign'), 'その記録のとおり')), array(array(false, false), true, true));
ks_update('projects', $pid, array('built_on' => '2010-04-01')); $sv(array('method' => 'date'));
ok('着工日を書面で確かめた：その旨を書く', array($none(), str_contains($form('setsumei'), '書面で確かめました'), str_contains($form('sign'), '書面で確かめました')), array(array(false, false), true, true));

echo "■ 報告システムの作業の種類（よくある質問 No.85）\n";
$z = array_fill_keys(array_merge(array_keys(ks_bases()), array_keys(ks_measures())), 0);
$agg = ks_rrs_materials(array(array('kind' => 'fukitsuke', 'part' => 'a', 'result' => '01', 'work_method' => '02', 'cutting' => '02', 'm_other' => 1) + $z, array('kind' => 'fukitsuke', 'part' => 'b', 'result' => '01', 'work_method' => '01', 'cutting' => '01', 'm_negative' => 1) + $z))['fukitsuke'];
ok('封じ込めと除去があれば除去', $agg['work'], '01');
ok('切断等と措置は除去の材料から', array($agg['cut'], array_keys($agg['measures'])), array('01', array('m_negative')));
$agg = ks_rrs_materials(array(array('kind' => 'sekko', 'part' => 'a', 'result' => '01', 'work_method' => '', 'cutting' => '02', 'm_wet' => 1) + $z, array('kind' => 'sekko', 'part' => 'b', 'result' => '03', 'work_method' => '', 'cutting' => '') + $z))['sekko'];
ok('作業の種類の欄が無い材料', array($agg['cut'], array_keys($agg['measures'])), array('02', array('m_wet')));
$agg = ks_rrs_materials(array(array('kind' => 'sekko', 'part' => 'a', 'result' => '03', 'work_method' => '', 'cutting' => '') + $z, array('kind' => 'sekko', 'part' => 'b', 'result' => '', 'work_method' => '', 'cutting' => '') + $z))['sekko'];
ok('「無」と未定が混ざれば有無は空（無と報告しない）', $agg['result'], '');

echo "■ 合言葉の間違いの回数\n";
$_SERVER['REMOTE_ADDR'] = '192.0.2.1'; for ($i = 0; $i < 10; $i++) ks_login_fails(true);
ok('同じ接続元を10回まで数える', ks_login_fails(), 10);
$_SERVER['REMOTE_ADDR'] = '192.0.2.2'; ok('ほかの接続元は止めない', ks_login_fails(), 0);

echo "\n確かめた数: {$n}  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n";
exit($bad ? 1 : 0);
