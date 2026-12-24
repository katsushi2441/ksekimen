<?php
/**
 * Kurage 石綿事前調査台帳 — 「石綿事前調査結果報告システム」（厚生労働省・環境省の電子報告）に入れる値。
 *
 * 項目の名前・並び・コードは、厚生労働省が公開している「一括申請用CSVファイル」の仕様（2026年1月5日版）と、
 * 同じ所で配っている一括申請様式（石綿事前調査結果報告システムの一括申請様式.xlsm・2026年1月9日）が CSV を書き出すやり方
 * （文字コードは Shift_JIS、改行は CRLF、見出しの行なし、値を , でつなぐ、改行を「CRLF」の文字に置き換える）に合わせた。
 * 報告システムには API が無いので、このシステムから送ることはしない。報告システムの「一括申請」で読み込めるかは、実機で確かめていない（未確認）。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/** 全角の欄にする（英数字・記号・空白・半角カナを全角に）。 */
function ks_rrs_zen(string $s): string { return mb_convert_kana($s, 'ASKV', 'UTF-8'); }
/** 全角にしてから区切りと改行を直す（先に CRLF にすると全角の ＣＲＬＦ になる）。 */
function ks_rrs_text(string $s, bool $multiline = false): string { return ks_rrs_clean(ks_rrs_zen($s), $multiline); }
/** 区切りの , と、改行を報告システムの決まりに合わせる。 */
function ks_rrs_clean(string $s, bool $multiline = false): string
{
    $s = str_replace(array("\r\n", "\r"), "\n", trim($s));
    $s = str_replace(array(',', '"'), array('，', '”'), $s);
    return $multiline ? str_replace("\n", 'CRLF', $s) : str_replace("\n", ' ', $s);
}
function ks_rrs_digits(string $s, int $max): string { return substr(preg_replace('/\D/', '', mb_convert_kana($s, 'n', 'UTF-8')), 0, $max); }
function ks_rrs_date(string $d): string { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? str_replace('-', '/', $d) : ''; }
/** 郵便番号を 3桁・4桁に分ける。 */
function ks_rrs_zip(string $z): array { $d = ks_rrs_digits($z, 7); return strlen($d) === 7 ? array(substr($d, 0, 3), substr($d, 3)) : array('', ''); }
/** 労働保険番号（14桁：府県2・所掌1・管轄2・基幹番号6・枝番号3）を分ける。形が違えば空。 */
function ks_labor_parts(string $s): array
{
    $d = ks_rrs_digits($s, 20);
    return strlen($d) === 14 ? array(substr($d, 0, 2), substr($d, 2, 1), substr($d, 3, 2), substr($d, 5, 6), substr($d, 11, 3)) : array('', '', '', '', '');
}
function ks_labor_ok(string $s): bool { return $s === '' || strlen(ks_rrs_digits($s, 20)) === 14; }
function ks_o(bool $b): string { return $b ? '○' : ''; }
function ks_int($n): string { return $n === null || $n === '' ? '' : (string)(int)round((float)$n); }

/**
 * 材料の記録を、報告システムの17の種類ごとにまとめる。
 * 有無：1つでも「有」なら有、なければ「みなし」が1つでもあればみなし、全部「無」なら無。調査中が残っていれば空（未定）として数える。
 * 根拠は、その種類の材料に付いた印を合わせたもの。作業の種類は、有・みなしの材料から 除去 → 封じ込め → 囲い込み の順で選び、
 * 切断等と措置は、選んだ作業の種類の材料から取る（報告システムのよくある質問 No.85）。作業の種類の欄が無い材料は、有・みなしの材料全部から取る。
 */
function ks_rrs_materials(array $mats): array
{
    $out = array();
    foreach (ks_material_kinds() as $k => $def) {
        $rows = array_values(array_filter($mats, fn($m) => $m['kind'] === $k));
        $o = array('kind' => $k, 'name' => $def['name'], 'n' => count($rows), 'result' => '', 'pending' => 0, 'bases' => array(), 'work' => '', 'cut' => '', 'measures' => array(), 'parts' => array());
        if ($rows) {
            $res = array_column($rows, 'result'); $o['pending'] = count(array_filter($res, fn($r) => $r === ''));
            $o['result'] = in_array('01', $res, true) ? '01' : (in_array('02', $res, true) ? '02' : ($o['pending'] ? '' : '03'));
            $live = array_values(array_filter($rows, fn($m) => in_array($m['result'], array('01', '02'), true)));
            $wk = $def['work'] ? array_values(array_filter(array_map(fn($m) => (string)$m['work_method'], $live), fn($w) => $w !== '')) : array();
            if ($wk) { sort($wk); $o['work'] = $wk[0]; }   // 01 除去・02 封じ込め・03 囲い込み
            foreach ($rows as $m) {
                $o['parts'][] = $m['part'];
                if ($m['result'] === '03') foreach (ks_bases() as $bk => $bt) if ((int)$m[$bk]) $o['bases'][$bk] = 1;
                if (in_array($m['result'], array('01', '02'), true) && ($o['work'] === '' || (string)$m['work_method'] === $o['work'])) {
                    if ($o['cut'] === '') $o['cut'] = (string)$m['cutting'];
                    foreach (ks_measures() as $mk => $mt) if ((int)$m[$mk]) $o['measures'][$mk] = 1;
                }
            }
            if ($o['result'] !== '03') $o['bases'] = array();
        }
        $out[$k] = $o;
    }
    return $out;
}

/**
 * 1件の工事の、報告システムに入れる値の一覧。
 * 戻り値：[ ['no'=>項番, 'group'=>区分, 'label'=>項目名, 'value'=>CSV に入れる値, 'show'=>画面に出す読みやすい値, 'need'=>入れるべき欄か, 'src'=>台帳のどこから] ... ]
 * $org = 元請（自社）の情報、$p = 工事、$s = 事前調査、$mats = 材料、$cons = 請負事業者、$spec = '20260105' か '2027'
 */
function ks_rrs_rows(array $org, array $p, array $s, array $mats, array $cons, string $spec = '20260105'): array
{
    $R = array(); $no = 0;
    $add = function (string $group, string $label, string $value, ?string $show = null, bool $need = false, string $src = '') use (&$R, &$no): void {
        $R[] = array('no' => ++$no, 'group' => $group, 'label' => $label, 'value' => $value, 'show' => $show ?? $value, 'need' => $need, 'src' => $src);
    };
    $simple = ks_simple_route($p);
    $isBuilding = $p['target'] === '建築物';
    $demo = $p['work_kind'] === '解体';
    $sheet = mb_substr(ks_rrs_clean(str_replace(',', '', (string)$p['name'])), 0, 30) ?: '事前調査結果等報告';
    $add('申請', 'シート名', $sheet, null, true, '工事の名称（30字まで）');
    $add('申請', '請負事業者数', (string)count($cons), null, false, '請負事業者の数');
    $old = $spec !== '2027';
    $add('申請', '労働安全衛生法（石綿障害予防規則）', $old ? '1' : '', $old ? '選ぶ' : '（2027年1月下旬からは使わない）', false, '両方の報告として出す');
    $add('申請', '大気汚染防止法', $old ? '1' : '', $old ? '選ぶ' : '（2027年1月下旬からは使わない）', false, '両方の報告として出す');
    [$z3, $z4] = ks_rrs_zip((string)$org['org_zip']);
    $add('元方（元請）事業者', '事業者の名称', ks_rrs_clean((string)$org['org_name']), null, true, '設定');
    $add('元方（元請）事業者', '代表者氏名', ks_rrs_clean((string)$org['org_rep']), null, true, '設定');
    $add('元方（元請）事業者', '郵便番号－区', $z3, null, true, '設定'); $add('元方（元請）事業者', '郵便番号－町域', $z4, null, true, '設定');
    $add('元方（元請）事業者', '都道府県・市区町村名等', ks_rrs_text((string)$org['org_addr1']), null, true, '設定');
    $add('元方（元請）事業者', '住所(続き)', ks_rrs_text((string)$org['org_addr2']), null, false, '設定');
    $add('元方（元請）事業者', '電話番号', ks_rrs_digits((string)$org['org_tel'], 11), null, true, '設定');
    $add('元方（元請）事業者', 'メールアドレス', ks_rrs_clean((string)$org['org_mail']), null, false, '設定');
    $add('元方（元請）事業者', '記載担当者－氏名', ks_rrs_clean((string)$org['writer_name']), null, false, '設定');
    $add('元方（元請）事業者', '記載担当者－電話番号', ks_rrs_digits((string)$org['writer_tel'], 11), null, false, '設定');
    $add('元方（元請）事業者', '記載担当者－メールアドレス', ks_rrs_clean((string)$org['writer_mail']), null, false, '設定');
    [$z3, $z4] = ks_rrs_zip((string)$p['client_zip']);
    $add('工事発注者', '事業者の名称', ks_rrs_clean((string)$p['client_name']), null, true, '工事・発注者');
    $add('工事発注者', '代表者氏名', ks_rrs_clean((string)$p['client_rep']), null, false, '工事・発注者');
    $add('工事発注者', '郵便番号－区', $z3, null, true, '工事・発注者'); $add('工事発注者', '郵便番号－町域', $z4, null, true, '工事・発注者');
    $add('工事発注者', '都道府県・市区町村名等', ks_rrs_text((string)$p['client_addr1']), null, true, '工事・発注者');
    $add('工事発注者', '住所(続き)', ks_rrs_text((string)$p['client_addr2']), null, false, '工事・発注者');
    $lp = (int)$p['labor_none'] ? array('', '', '', '', '') : ks_labor_parts((string)$p['labor_no']);
    foreach (array('労保府県コード', '労保所掌コード', '労保管轄コード', '労保基幹番号', '労保枝番号') as $i => $t) $add('工事現場', $t, $lp[$i], null, !(int)$p['labor_none'], '工事・労働保険番号');
    $add('工事現場', '労働保険番号－なし（又は不明）', (int)$p['labor_none'] ? '1' : '0', (int)$p['labor_none'] ? '選ぶ' : '', false, '工事');
    [$z3, $z4] = ks_rrs_zip((string)$p['place_zip']);
    $add('工事現場', '郵便番号－区', $z3, null, true, '工事・場所'); $add('工事現場', '郵便番号－町域', $z4, null, true, '工事・場所');
    $add('工事現場', '都道府県・市区町村名等', ks_rrs_text((string)$p['place_addr1']), null, true, '工事・場所');
    $add('工事現場', '住所(続き)', ks_rrs_text((string)$p['place_addr2']), null, false, '工事・場所');
    $add('工事現場', '工事の名称', ks_rrs_text((string)$p['name']), null, true, '工事');
    $add('工事現場', '工事の概要', ks_rrs_text((string)$p['overview'], true), ks_rrs_clean((string)$p['overview']), true, '工事');
    $add('工事現場', '建築物又は工作物の新築工事の着工日', (int)$p['built_unknown'] ? '' : ks_rrs_date((string)$p['built_on']), null, !(int)$p['built_unknown'], '工事・建物');
    $add('工事現場', '建築物又は工作物の新築工事の着工日（不明）', (int)$p['built_unknown'] ? '1' : '0', (int)$p['built_unknown'] ? '選ぶ' : '', false, '工事・建物');
    $add('建築物の概要', '耐火', $isBuilding ? (string)$p['fireproof'] : '', $isBuilding ? (ks_fireproof()[$p['fireproof']] ?? '') : '', $isBuilding, '工事・建物');
    $add('建築物の概要', '構造', $isBuilding ? (string)$p['structure'] : '', $isBuilding ? (ks_structures()[$p['structure']] ?? '') : '', $isBuilding, '工事・建物');
    $add('建築物の概要', '延べ面積', $isBuilding ? ks_int($p['total_area']) : '', null, $isBuilding, '工事・建物（㎡・整数）');
    $add('建築物の概要', '階数', $isBuilding ? ks_int($p['floors']) : '', null, $isBuilding, '工事・建物');
    $add('建築物の概要', '階数（地下階）', $isBuilding ? ks_int($p['basement']) : '', null, false, '工事・建物');
    foreach (ks_kosakubutsu() as $k => $t) $add('工作物の概要', $t, ks_o(!$isBuilding && (int)$p[$k]), null, false, '工事・工作物');
    $add('工作物の概要', '船舶', '', null, false, '（このシステムは船舶を扱わない）');
    $add('工事', '解体の作業の対象となる床面積の合計', $isBuilding && $demo ? ks_int($p['demo_area']) : '', null, $isBuilding && $demo, '工事（㎡・整数）');
    $add('工事', '解体工事又は改修工事の実施期間（From）', ks_rrs_date((string)$p['start_on']), null, true, '工事');
    $add('工事', '解体工事又は改修工事の実施期間（To）', ks_rrs_date((string)$p['end_on']), null, true, '工事');
    $amt = ($isBuilding && $demo) || $p['amount'] === null || $p['amount'] === '' ? null : (int)round((float)$p['amount']);
    $add('工事', '請負金額(億)', $amt === null ? '' : (string)intdiv($amt, 100000000), null, $amt !== null, '工事（税込・事前調査の費用を除く）');
    $add('工事', '請負金額(万)', $amt === null ? '' : (string)intdiv($amt % 100000000, 10000), $amt === null ? '' : number_format($amt) . ' 円 → ' . intdiv($amt % 100000000, 10000) . ' 万（1万円未満は切り捨て）', $amt !== null, '工事');
    $add('工事', '石綿に関する作業の開始時期', $simple ? '' : ks_rrs_date((string)$p['asb_start_on']), null, false, '工事');
    $add('事前調査', '事前調査の終了年月日', ks_rrs_date((string)$s['finished_on']), null, true, '事前調査');
    $add('事前調査', '分析による調査を行った箇所', $simple ? '' : ks_rrs_text((string)$s['analysis_spots'], true), $simple ? '' : ks_rrs_clean((string)$s['analysis_spots']), !$simple && (int)$s['analysis_done'], '事前調査・分析');
    $add('事前調査', '対象の工事が該当するもの（平成18年9月1日以降に着工したとき）', $simple ? ((string)$p['post2006_kind'] ?: '01') : '', $simple ? (ks_post2006_kinds()[(string)$p['post2006_kind'] ?: '01']) : '（平成18年9月1日より前・不明のときは空）', $simple, '工事・建物');
    $add('元方の調査・分析者', '事前調査を実施した者の氏名', $simple ? '' : ks_rrs_clean((string)$s['surveyor_name']), null, !$simple, '事前調査');
    $add('元方の調査・分析者', '事前調査を実施した者の講習実施機関の名称', $simple ? '' : ks_rrs_text((string)$s['surveyor_org']), null, !$simple, '事前調査');
    $cls = $simple ? '' : trim((string)$s['surveyor_class']);
    $add('元方の調査・分析者', '事前調査を行った者が受講した建築物石綿含有建材調査者講習等登録規程の区分', $cls, implode('・', array_map(fn($c) => ks_surveyor_classes()[$c] ?? $c, array_filter(explode(' ', $cls)))), !$simple, '事前調査（複数は半角空白で区切る）');
    $add('元方の調査・分析者', '分析調査を実施した者の氏名', $simple ? '' : ks_rrs_clean((string)$s['analyst_name']), null, !$simple && (int)$s['analysis_done'], '事前調査・分析');
    $add('元方の調査・分析者', '所属する機関又は法人の名称', $simple ? '' : ks_rrs_clean((string)$s['analyst_belong']), null, !$simple && (int)$s['analysis_done'], '事前調査・分析');
    $add('元方の調査・分析者', '分析調査を実施した者の講習実施機関の名称', $simple ? '' : ks_rrs_text((string)$s['analyst_org']), null, false, '事前調査・分析');
    $add('元方の調査・分析者', '作業に係る石綿作業主任者の氏名', $simple ? '' : ks_rrs_clean((string)$p['chief_name']), null, false, '工事');
    $add('自由記載', '自由記載欄', ks_rrs_text((string)$p['free_note'], true), ks_rrs_clean((string)$p['free_note']), false, '工事');
    $agg = ks_rrs_materials($mats);
    foreach (ks_material_kinds() as $k => $def) {
        $a = $agg[$k]; $use = !$simple && $a['n'] > 0; $res = $use ? $a['result'] : '';
        $g = '材料：' . $def['name'];
        $add($g, '石綿含有の有無', $res, $use ? (array('01' => '有', '02' => '有とみなす', '03' => '無')[$res] ?? '未定（調査中の材料がある）') . '（' . $a['n'] . '件）' : '', $use, '材料');
        foreach (ks_bases() as $bk => $bt) $add($g, '含有無しと判断した根拠_' . $bt, ks_o($use && !empty($a['bases'][$bk])), null, false, '材料');
        if ($def['work']) $add($g, '作業の種類', $use && in_array($res, array('01', '02'), true) ? $a['work'] : '', $use && $a['work'] ? ks_work_methods()[$a['work']] : '', $use && in_array($res, array('01', '02'), true), '材料');
        $add($g, '切断等の有無', $use && in_array($res, array('01', '02'), true) ? $a['cut'] : '', $use && $a['cut'] ? ks_cutting()[$a['cut']] : '', $use && in_array($res, array('01', '02'), true), '材料');
        foreach (ks_measures() as $mk => $mt) $add($g, '作業時の措置_' . $mt, ks_o($use && in_array($res, array('01', '02'), true) && !empty($a['measures'][$mk])), null, false, '材料');
    }
    foreach (array_values($cons) as $i => $c) {
        $g = '請負事業者' . ($i + 1);
        $add($g, '事業者の名称', ks_rrs_clean((string)$c['name']), null, true, '請負事業者');
        $add($g, '労働保険番号－元方（元請）事業と同じ', (int)$c['labor_same'] ? '1' : '0', (int)$c['labor_same'] ? '選ぶ' : '', false, '請負事業者');
        $cp = ((int)$c['labor_same'] || (int)$c['labor_none']) ? array('', '', '', '', '') : ks_labor_parts((string)$c['labor_no']);
        foreach (array('労保府県コード', '労保所掌コード', '労保管轄コード', '労保基幹番号', '労保枝番号') as $j => $t) $add($g, $t, $cp[$j], null, false, '請負事業者');
        $add($g, '労働保険番号－なし（又は不明）', (int)$c['labor_none'] ? '1' : '0', (int)$c['labor_none'] ? '選ぶ' : '', false, '請負事業者');
        [$z3, $z4] = ks_rrs_zip((string)$c['zip']);
        $add($g, '郵便番号－区', $z3, null, false, '請負事業者'); $add($g, '郵便番号－町域', $z4, null, false, '請負事業者');
        $add($g, '都道府県・市区町村名等', ks_rrs_text((string)$c['addr1']), null, true, '請負事業者');
        $add($g, '住所（続き）', ks_rrs_text((string)$c['addr2']), null, false, '請負事業者');
        $add($g, '電話番号', ks_rrs_digits((string)$c['tel'], 11), null, false, '請負事業者');
        $add($g, '事前調査を実施した者の氏名', ks_rrs_clean((string)$c['surveyor_name']), null, false, '請負事業者');
        $add($g, '事前調査を実施した者の講習実施機関の名称', ks_rrs_text((string)$c['surveyor_org']), null, false, '請負事業者');
        $add($g, '事前調査を行った者が受講した建築物石綿含有建材調査者講習等登録規程の区分', trim((string)$c['surveyor_class']), implode('・', array_map(fn($x) => ks_surveyor_classes()[$x] ?? $x, array_filter(explode(' ', (string)$c['surveyor_class'])))), false, '請負事業者');
        $add($g, '分析調査を実施した者の氏名', ks_rrs_clean((string)$c['analyst_name']), null, false, '請負事業者');
        $add($g, '分析調査を実施した者の講習実施機関の名称', ks_rrs_text((string)$c['analyst_org']), null, false, '請負事業者');
        $add($g, '作業に係る石綿作業主任者の氏名', ks_rrs_clean((string)$c['chief_name']), null, false, '請負事業者');
    }
    for ($i = 0; $i < 5; $i++) $add('その他', '（空データ・固定）', '', '', false, '仕様で決まった空の欄');
    return $R;
}
/** 一括申請 CSV の1行（Shift_JIS に直す前の文字列）。 */
function ks_rrs_line(array $rows): string { return implode(',', array_column($rows, 'value')); }
/** 入れるべきなのに空の欄。 */
function ks_rrs_missing(array $rows): array { return array_values(array_filter($rows, fn($r) => $r['need'] && $r['value'] === '')); }
/** 項目の数の決まり：申請の部分301項目＋請負事業者19項目×数＋空の欄5項目（仕様の項番1〜325）。 */
function ks_rrs_expected_count(int $contractors): int { return 301 + 19 * $contractors + 5; }
