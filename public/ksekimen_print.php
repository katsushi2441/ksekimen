<?php
/**
 * Kurage 石綿事前調査台帳 — 印刷（ブラウザで印刷する）。
 * 欄は、条文で決まっている事項（石綿則第3条第7項・第8項、大防法第18条の15、大防則第16条の7〜第16条の10、建設リサイクル法第10条・分別解体等省令第2条）をもとに決めた独自の書式。
 * 役所の様式（届出書・報告書）の写しではない。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/** 印刷できるもの。 */
/** 材料の種類と名前を1つにする（名前が種類で始まるときは名前だけ・同じなら種類だけ）。 */
function ks_material_label(string $kind, string $name): string
{
    if ($name === '' || $name === $kind) return $kind;
    if (str_starts_with($name, $kind)) return $name;
    if (str_starts_with($name, '（')) return $kind . $name;
    return $kind . '（' . $name . '）';
}
function ks_forms(): array
{
    return array(
        'sign'     => array('name' => '現場の掲示（事前調査の結果）', 'size' => 'A3 landscape', 'basis' => '石綿則第3条第8項・大防法第18条の15第5項・大防則第16条の9・第16条の10'),
        'record'   => array('name' => '事前調査結果の記録（写真つき）', 'size' => 'A4 portrait', 'basis' => '石綿則第3条第7項・大防法第18条の15第3項・大防則第16条の8'),
        'setsumei' => array('name' => '発注者への説明の書面（下書き）', 'size' => 'A4 portrait', 'basis' => '大防法第18条の15第1項・大防則第16条の6・第16条の7'),
        'rrs'      => array('name' => '報告システムに入れる値の一覧', 'size' => 'A4 portrait', 'basis' => '石綿則第4条の2・大防法第18条の15第6項'),
        'recycle'  => array('name' => '建設リサイクル法の届出の項目', 'size' => 'A4 portrait', 'basis' => '建設リサイクル法第10条・分別解体等省令第2条・施行規則第2条'),
    );
}
function ks_print_head(string $title, string $size): void
{
    ks_head($title);
    $land = str_contains($size, 'landscape');
    echo '<style>@page{size:' . h($size) . ';margin:10mm}'
       . '.pf{max-width:' . ($land ? '1180px' : '780px') . ';margin:0 auto;padding:14px;background:#fff}'
       . '.pf h1{text-align:center;font-size:19px;letter-spacing:.12em;margin:0 0 6px}.pf .sub{text-align:center;font-size:11px;color:#444;margin:0 0 8px}'
       . '.pf .hd{display:flex;justify-content:space-between;gap:12px;font-size:11.5px;margin:0 0 6px;flex-wrap:wrap}'
       . 'table.f{border-collapse:collapse;width:100%;margin:0 0 8px;font-size:11px;line-height:1.5}table.f th,table.f td{border:1px solid #333;padding:3px 6px;vertical-align:top;word-break:break-word}table.f th{background:#eee;font-weight:700;white-space:normal;font-size:10.5px;text-align:left}'
       . 'table.f.sm{font-size:10px}table.f th.v{width:11em}table.f td.c,table.f th.c{text-align:center}.blk{break-inside:avoid;page-break-inside:avoid}.ft{font-size:9px;color:#555;margin-top:6px}'
       . '.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}.ph figure{margin:0;border:1px solid #999;padding:4px;break-inside:avoid}.ph img{width:100%;height:150px;object-fit:contain;background:#f4f4f4}.ph figcaption{font-size:9.5px}'
       . '.sign{border:4px solid #8a4b12;padding:18px 22px}.sign h1{font-size:34px;letter-spacing:.08em;margin:0 0 4px}.sign .lead{text-align:center;font-size:15px;margin:0 0 12px}.sign table.f{font-size:16px}.sign table.f th{font-size:14px;width:13em}.sign .big{font-size:22px;font-weight:900}'
       . '@media print{.pf{padding:0;max-width:none}body{font-size:10pt}}'
       . '</style>';
    echo '<div class="pf"><p class="noprint" style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn" onclick="print()">印刷する</button><button class="btn gray" onclick="history.length>1?history.back():close()">戻る</button><span class="mut">用紙：' . h(str_replace(array('A4 portrait', 'A3 landscape'), array('A4 縦', 'A3 横'), $size)) . '（印刷の設定で用紙を合わせてください。「背景のグラフィック」を入れると見出しの色が出ます）</span></p>';
}
function ks_print_foot(string $form): void
{
    $f = ks_forms()[$form];
    echo '<p class="ft">' . h($f['name']) . '（' . KS_NAME . ' の書式。役所の様式の写しではありません）・' . h($f['basis']) . '・印刷 ' . h(ks_now()) . '</p></div></body></html>';
}
function ks_d(string $d): string { return $d === '' ? '' : ks_wareki($d) . '（' . $d . '）'; }
function ks_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); if (!isset(ks_forms()[$f])) { ks_404(); return; }
    $p = ks_project((int)($_GET['id'] ?? 0)); if (!$p) { ks_404('工事を選んでください'); return; }
    $fn = 'ks_form_' . $f; $fn($p, ks_survey((int)$p['id']), ks_materials((int)$p['id']), ks_forms()[$f]['size']);
}
/** 材料ごとの有無の概要（掲示・説明で使う）。 */
function ks_material_summary_rows(array $mats): string
{
    $o = '';
    foreach ($mats as $m) {
        $kd = ks_material_kinds()[$m['kind']] ?? array('name' => $m['kind']);
        $o .= '<tr><td>' . h($m['part']) . '</td><td>' . h(ks_material_label((string)$kd['name'], (string)$m['name'])) . '</td><td class="c"><b>' . h(array('01' => '有', '02' => '有とみなす', '03' => '無')[$m['result']] ?? '調査中') . '</b></td></tr>';
    }
    return $o;
}
function ks_method_text(array $s): string
{
    $t = ks_survey_methods()[$s['method']] ?? '';
    if ($s['method'] === 'full') $t = '書面調査' . ((int)$s['doc_none'] ? '（設計図書等の文書なし）' : '') . '・目視調査' . ((int)$s['analysis_done'] ? '・分析による調査' : '');
    return $t;
}
function ks_tokutei_kinds(array $mats): array
{
    $o = array(); foreach ($mats as $m) if (in_array($m['result'], array('01', '02'), true)) $o[ks_material_kinds()[$m['kind']]['name'] ?? $m['kind']] = 1;
    return array_keys($o);
}

/**
 * 調査の結果の状態（掲示・説明の書面・記録で同じ判定を使う）。
 * 「ありませんでした」と書いてよい（none）のは、調査終了日が入っていて、材料の記録が1件以上あり、全部が「無」のときだけ。
 * open＝調べ終わっていない / live＝有・みなしがある / date＝着工日を書面で確かめた / prior＝前の調査の記録による（材料の記録なし） / none＝全部「無」
 */
function ks_survey_state(array $p, array $s, array $mats): array
{
    $live = (bool)array_filter($mats, fn($m) => in_array($m['result'], array('01', '02'), true));
    $pend = count(array_filter($mats, fn($m) => !in_array($m['result'], array('01', '02', '03'), true)));
    $date = ks_simple_route($p) && $s['method'] === 'date'; $prior = $s['method'] === 'prior' && !$mats;
    $why = array();
    if ($pend) $why[] = '石綿の有無が決まっていない材料が ' . $pend . ' 件';
    if (!$mats && !$date && !$prior) $why[] = '材料の記録がありません';
    if ($prior && trim((string)$s['prior_record']) === '') $why[] = '前の調査の記録が入っていません';
    if ((string)$s['finished_on'] === '') $why[] = '調査終了日が入っていません';
    return array('live' => $live, 'open' => (bool)$why, 'why' => implode('・', $why), 'date' => $date, 'prior' => $prior,
        'none' => !$why && !$live && !$date && !$prior, 'hard' => ks_hard_to_see($s, $mats) !== '');
}
/** 目視で確かめられなかった材料の有無と場所（事前調査の欄と、材料の印から）。無ければ ''。 */
function ks_hard_to_see(array $s, array $mats): string
{
    $parts = array_values(array_unique(array_column(array_filter($mats, fn($m) => (int)($m['visual_hard'] ?? 0)), 'part'))); $t = trim((string)$s['hard_to_see']);
    return $t . ($parts ? ($t !== '' ? "\n" : '') . '（印を付けた材料：' . implode('、', $parts) . '）' : '');
}

/* ---------- 現場の掲示 ---------- */
function ks_form_sign(array $p, array $s, array $mats, string $size): void
{
    $org = ks_org(); $st = ks_survey_state($p, $s, $mats); $simple = $st['date']; $tk = ks_tokutei_kinds($mats);
    $res = $st['live'] ? '石綿を含む（含むとみなす）建材があります' : ($st['open'] ? '' : ($simple ? '新築工事の着工日（' . ks_wareki((string)$p['built_on']) . '）を書面で確かめました' : ($st['prior'] ? '前の調査の記録を確かめました（結果はその記録のとおり）' : '石綿を含む建材はありませんでした')));
    if ($st['open']) $res .= ($res !== '' ? '。' : '') . '調査が終わっていません（' . $st['why'] . '）';
    elseif ($st['none'] && $st['hard']) $res .= '。目視で確かめられなかった材料は、見られるようになったときに調べます';
    ks_print_head('掲示_' . $p['name'], $size);
    echo '<div class="sign"><h1>石綿（アスベスト）事前調査結果</h1><p class="lead">この工事では、解体・改修の作業の前に、石綿が使われているかを' . ($st['open'] ? '調べています。' : '調べました。') . '</p>'
       . '<table class="f"><tr><th>工事の名称</th><td><b>' . h($p['name']) . '</b></td></tr><tr><th>工事の場所・期間</th><td>' . h(trim($p['place_addr1'] . $p['place_addr2'])) . '　' . h(ks_wareki((string)$p['start_on'])) . ' 〜 ' . h(ks_wareki((string)$p['end_on'])) . '</td></tr>'
       . '<tr><th>元請業者（名称・住所・代表者）</th><td>' . h($org['org_name']) . '　' . h(trim($org['org_addr1'] . $org['org_addr2'])) . '　代表者 ' . h($org['org_rep']) . ($org['org_tel'] ? '　電話 ' . h($org['org_tel']) : '') . '</td></tr>'
       . '<tr><th>調査終了日</th><td class="big">' . h(ks_wareki((string)$s['finished_on'])) . '</td></tr><tr><th>調査の方法</th><td>' . h(ks_method_text($s)) . '</td></tr>'
       . '<tr><th>調査の結果</th><td class="big">' . h($res) . '</td></tr>'
       . ($tk ? '<tr><th>特定建築材料の種類</th><td class="big">' . h(implode('、', $tk)) . '</td></tr>' : '') . ($s['surveyor_name'] ? '<tr><th>調査を行った者</th><td>' . h($s['surveyor_name']) . '</td></tr>' : '') . '</table>';
    if (!$simple && $mats) echo '<table class="f"><tr><th style="width:auto">調べた部分</th><th style="width:auto">材料</th><th class="c" style="width:8em">石綿</th></tr>' . ks_material_summary_rows($mats) . '</table>';
    echo '</div>';
    ks_print_foot('sign');
}

/* ---------- 事前調査結果の記録 ---------- */
function ks_form_record(array $p, array $s, array $mats, string $size): void
{
    $org = ks_org(); $simple = ks_simple_route($p) && $s['method'] === 'date'; $cls = array_map(fn($c) => ks_surveyor_classes()[$c] ?? $c, array_filter(explode(' ', (string)$s['surveyor_class'])));
    ks_print_head('事前調査結果の記録_' . $p['name'], $size);
    echo '<div class="hd"><span><b>' . h($org['org_name']) . '</b></span><span>作成 ' . h(ks_wareki(ks_today())) . '</span></div><h1>石綿 事前調査結果の記録</h1><p class="sub">保存：調査終了日から3年（石綿則第3条第7項）・解体等工事が終了した日から3年（大防則第16条の8）</p>';
    echo '<table class="f blk"><tr><th class="v">事業者の名称・住所・電話</th><td>' . h($org['org_name']) . '　' . h(trim($org['org_zip'] . ' ' . $org['org_addr1'] . $org['org_addr2'])) . '　' . h($org['org_tel']) . '</td></tr>'
       . '<tr><th class="v">発注者（氏名・名称・住所・代表者）</th><td>' . h($p['client_name']) . '　' . h(trim($p['client_zip'] . ' ' . $p['client_addr1'] . $p['client_addr2'])) . ($p['client_rep'] ? '　代表者 ' . h($p['client_rep']) : '') . '</td></tr>'
       . '<tr><th class="v">作業場所の住所</th><td>' . h(trim($p['place_zip'] . ' ' . $p['place_addr1'] . $p['place_addr2'])) . '</td></tr><tr><th class="v">工事の名称</th><td><b>' . h($p['name']) . '</b></td></tr><tr><th class="v">工事の概要</th><td>' . nl2br(h($p['overview'])) . '</td></tr>'
       . '<tr><th class="v">調査終了日</th><td>' . h(ks_d((string)$s['finished_on'])) . '</td></tr><tr><th class="v">新築工事の着工日</th><td>' . ((int)$p['built_unknown'] ? '分からない' : h(ks_d((string)$p['built_on']))) . '</td></tr>'
       . '<tr><th class="v">建築物等の構造・概要</th><td>' . h($p['target']) . '　' . h(ks_structures()[$p['structure']] ?? '') . '　' . h(ks_fireproof()[$p['fireproof']] ?? '') . ($p['total_area'] !== null && $p['total_area'] !== '' ? '　延べ面積 ' . h(ks_m2($p['total_area'])) : '') . ($p['floors'] ? '　地上' . (int)$p['floors'] . '階' : '') . ($p['basement'] ? '・地下' . (int)$p['basement'] . '階' : '') . '</td></tr>'
       . '<tr><th class="v">調査の方法</th><td>' . h(ks_method_text($s)) . ((int)$s['analysis_done'] ? '' : '') . '</td></tr></table>';
    if (!$simple) {
        echo '<table class="f blk"><tr><th class="v">書面調査の結果</th><td>' . ((int)$s['doc_none'] ? '設計図書等の文書なし。' : '') . nl2br(h($s['doc_result'])) . '</td></tr><tr><th class="v">目視調査の結果</th><td>' . nl2br(h($s['visual_result'])) . '</td></tr>'
           . ($s['prior_record'] ? '<tr><th class="v">前の調査の記録</th><td>' . h($s['prior_record']) . '</td></tr>' : '')
           . '<tr><th class="v">目視で確かめられなかった材料の有無と場所</th><td>' . (ks_hard_to_see($s, $mats) !== '' ? nl2br(h(ks_hard_to_see($s, $mats))) : (ks_survey_state($p, $s, $mats)['open'] ? '（記入なし・調査が終わっていません）' : 'なし')) . '</td></tr>'
           . '<tr><th class="v">事前調査を行った者</th><td>' . h($s['surveyor_name']) . ($cls ? '（' . h(implode('・', $cls)) . '）' : '') . ($s['surveyor_cert'] ? '　修了証明書などの番号 ' . h($s['surveyor_cert']) : '') . ($s['surveyor_org'] ? '　講習実施機関 ' . h($s['surveyor_org']) : '') . ($s['other_surveyors'] ? '<br>' . nl2br(h($s['other_surveyors'])) : '') . '<br><span style="font-size:9.5px">※調査者であることを証明する書類の写しを、この記録と一緒に保存する（石綿則第3条第7項第11号・大防則第16条の8第2項）</span></td></tr>'
           . ((int)$s['analysis_done'] ? '<tr><th class="v">分析調査</th><td>行った者：' . h($s['analyst_name']) . '（' . h($s['analyst_belong']) . '）' . ($s['analyst_org'] ? '　講習実施機関 ' . h($s['analyst_org']) : '') . '<br>箇所：' . nl2br(h($s['analysis_spots'])) . ($s['analysis_finished_on'] ? '<br>終えた日：' . h(ks_d((string)$s['analysis_finished_on'])) : '') . '<br><span style="font-size:9.5px">※分析調査を行った者が定める者であることを証明する書類の写しを保存する（同第12号）</span></td></tr>' : '') . '</table>';
        echo '<table class="f"><tr><th>部位・場所</th><th>材料</th><th class="c">石綿</th><th>無と判断した根拠・分析</th><th>作業の種類・切断等・措置</th></tr>';
        foreach ($mats as $m) {
            $kd = ks_material_kinds()[$m['kind']] ?? array('name' => $m['kind'], 'todokede' => false);
            $bs = array(); foreach (ks_bases() as $bk => $bt) if ((int)$m[$bk]) $bs[] = $bt;
            $ms = array(); foreach (ks_measures() as $mk => $mt) if ((int)$m[$mk]) $ms[] = $mt;
            echo '<tr class="blk"><td>' . h($m['part']) . ((int)$m['visual_hard'] ? '<br>（目視で確かめられなかった）' : '') . '</td><td>' . h(ks_material_label((string)$kd['name'], (string)$m['name'])) . ($m['level'] ? '<br>レベル' . h($m['level']) . '（通称）' : '') . ($m['area'] !== null && $m['area'] !== '' ? '<br>' . h(ks_m2($m['area'])) : '') . ($kd['todokede'] ? '<br>※届出対象の材料' : '') . '</td>'
               . '<td class="c"><b>' . h(array('01' => '有', '02' => '有とみなす', '03' => '無')[$m['result']] ?? '調査中') . '</b></td><td>' . h(implode('・', $bs)) . ((int)$m['analyzed'] ? '<br>分析：' . h(trim($m['analysis_lab'] . ' ' . $m['analysis_method'] . ' ' . $m['sample_no'])) . '<br>' . h($m['analysis_result']) : '') . '</td>'
               . '<td>' . h(implode('　', array_filter(array(ks_work_methods()[$m['work_method']] ?? '', $m['cutting'] ? '切断等：' . (ks_cutting()[$m['cutting']] ?? '') : '')))) . ($ms ? '<br>' . h(implode('・', $ms)) : '') . ($m['note'] ? '<br>' . h($m['note']) : '') . '</td></tr>';
        }
        echo '</table>';
        $ph = array_values(array_filter($mats, fn($m) => $m['photo'] !== ''));
        if ($ph) { echo '<h3 style="font-size:13px;margin:10px 0 4px">写真</h3><div class="ph">'; foreach ($ph as $m) echo '<figure><img src="' . h(ks_u('photo', array('id' => $m['id']))) . '" alt="' . h($m['part']) . '"><figcaption>' . h($m['part']) . '・' . h(ks_material_kinds()[$m['kind']]['name'] ?? '') . '・' . h(ks_result_short((string)$m['result'])) . '</figcaption></figure>'; echo '</div>'; }
    } else echo '<p style="font-size:11px">新築工事の着工日が平成18年9月1日以降であることを設計図書等の文書で確かめたので、記録する事項は石綿則第3条第7項第1号〜第4号です。</p>';
    ks_print_foot('record');
}

/* ---------- 発注者への説明の書面 ---------- */
function ks_form_setsumei(array $p, array $s, array $mats, string $size): void
{
    $org = ks_org(); $tod = ks_todokede_materials($mats); $live = array_values(array_filter($mats, fn($m) => in_array($m['result'], array('01', '02'), true)));
    $st = ks_survey_state($p, $s, $mats);
    $res = $st['live'] ? '特定工事に当たります（石綿を含有する、または含有するとみなす建築材料があります）。' : ($st['open'] ? '' : ($st['date'] ? '新築工事の着工日（' . ks_wareki((string)$p['built_on']) . '）が平成18年9月1日以降であることを、書面で確かめました。'
        : ($st['prior'] ? '前の調査の記録（' . $s['prior_record'] . '）を確かめました。石綿の有無は、その記録のとおりです。' : 'この調査では、特定建築材料（石綿を含有する建築材料）はありませんでした。')));
    if ($st['open']) $res .= '調査が終わっていません（' . $st['why'] . '）。終わってから作り直してください。';
    elseif ($st['none'] && $st['hard']) $res .= '目視で確かめられなかった材料は、見られるようになったときに調べます。';
    $cls = array_map(fn($c) => ks_surveyor_classes()[$c] ?? $c, array_filter(explode(' ', (string)$s['surveyor_class'])));
    ks_print_head('説明の書面_' . $p['name'], $size);
    echo '<div class="hd"><span>' . h($p['client_name']) . '　様</span><span>' . h(ks_wareki(ks_today())) . '</span></div><h1>解体等工事に係る事前調査の結果の説明</h1>'
       . '<p style="font-size:11.5px;margin:10px 0">大気汚染防止法第18条の15第1項に基づき、次のとおり説明します。　元請業者：' . h($org['org_name']) . '（' . h(trim($org['org_addr1'] . $org['org_addr2'])) . '）</p>'
       . '<table class="f blk"><tr><th class="v">工事の名称・場所</th><td>' . h($p['name']) . '　' . h(trim($p['place_addr1'] . $p['place_addr2'])) . '</td></tr>'
       . '<tr><th class="v">事前調査を終了した年月日</th><td>' . h(ks_d((string)$s['finished_on'])) . '</td></tr><tr><th class="v">事前調査の方法</th><td>' . h(ks_method_text($s)) . '</td></tr>'
       . '<tr><th class="v">調査を行った者の氏名・定める者に当たることを明らかにする事項</th><td>' . h($s['surveyor_name']) . ($cls ? '（' . h(implode('・', $cls)) . '）' : '') . ($s['surveyor_cert'] ? '　番号 ' . h($s['surveyor_cert']) : '') . '</td></tr>'
       . '<tr><th class="v">調査の結果</th><td>' . h($res) . '</td></tr></table>';
    if ($live) {
        echo '<table class="f"><tr><th>使用箇所</th><th>特定建築材料の種類</th><th>使用面積</th><th>作業の種類</th></tr>';
        foreach ($live as $m) echo '<tr><td>' . h($m['part']) . '</td><td>' . h(ks_material_kinds()[$m['kind']]['name'] ?? '') . '（' . h(ks_result_short((string)$m['result'])) . '）</td><td>' . h($m['area'] !== null && $m['area'] !== '' ? ks_m2($m['area']) : '') . '</td><td>' . h(ks_work_methods()[$m['work_method']] ?? '') . '</td></tr>';
        echo '</table><table class="f blk"><tr><th class="v">特定粉じん排出等作業の実施の期間</th><td>' . h(ks_wareki((string)($p['asb_start_on'] ?: $p['start_on']))) . ' 〜 </td></tr><tr><th class="v">特定粉じん排出等作業の方法</th><td style="height:5em"></td></tr>'
           . ($tod ? '<tr><th class="v">届出対象特定工事</th><td>当たります。発注者が、作業の開始の日の14日前までに都道府県知事に届け出ます（法第18条の17）。作業の方法が法第18条の19の方法によらないときは、その理由も説明します。</td></tr>' : '') . '</table>';
    }
    echo '<p style="font-size:10px">この書面は ' . KS_NAME . ' が台帳の記録から作った下書きです。作業の方法など空欄は、元請が書き足してください。届出対象特定工事の届出書（大防則第10条の4）の事項は、この書面には入れていません。</p>';
    ks_print_foot('setsumei');
}

/* ---------- 報告システムに入れる値 ---------- */
function ks_form_rrs(array $p, array $s, array $mats, string $size): void
{
    $rows = ks_rrs_for((int)$p['id']);
    ks_print_head('報告システムに入れる値_' . $p['name'], $size);
    echo '<h1>石綿事前調査結果報告システムに入れる値</h1><p class="sub">' . h($p['name']) . '・一括申請用 CSV（' . (ks_set('rrs_spec') === '2027' ? '2027年1月下旬版' : '2026年1月5日版') . '）の項目の並び・入れるべき空欄は「未入力」</p><table class="f sm"><tr><th class="c">項番</th><th>区分</th><th>項目</th><th>入れる値</th></tr>';
    foreach ($rows as $r) {
        if ($r['group'] === 'その他') continue;
        if ($r['value'] === '' && !$r['need']) continue;
        echo '<tr><td class="c">' . $r['no'] . '</td><td>' . h($r['group']) . '</td><td>' . h($r['label']) . '</td><td>' . ($r['value'] === '' ? '<b>未入力</b>' : h($r['show'] !== '' ? $r['show'] : $r['value'])) . '</td></tr>';
    }
    echo '</table><p style="font-size:10px">値の入っていない任意の欄は省いています。全部の欄は画面または CSV で見られます。</p>';
    ks_print_foot('rrs');
}

/* ---------- 建設リサイクル法 ---------- */
function ks_form_recycle(array $p, array $s, array $mats, string $size): void
{
    $n = ks_recycle_need($p);
    ks_print_head('建設リサイクル法の届出の項目_' . $p['name'], $size);
    echo '<h1>建設リサイクル法の届出に要る情報</h1><p class="sub">' . h($p['name']) . '・届出は発注者が工事に着手する日の7日前まで（法第10条第1項）・届出書は窓口の様式を使う</p>'
       . '<p style="font-size:11px">要否の目安：' . h($n['text']) . '（' . h($n['basis']) . '）</p><table class="f"><tr><th>項目</th><th>この工事の値</th><th>根拠</th></tr>';
    foreach (ks_recycle_items($p, $s, $mats) as $it) echo '<tr><td>' . h($it[0]) . '</td><td>' . (trim((string)$it[1]) === '' ? '<b>未入力</b>' : nl2br(h($it[1]))) . '</td><td style="white-space:nowrap">' . h($it[2]) . '</td></tr>';
    echo '</table>';
    ks_print_foot('recycle');
}
