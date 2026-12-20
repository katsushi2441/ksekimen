<?php
/**
 * デモの見本（架空の解体・リフォーム会社と工事5件）。会社・人名・住所・電話・労働保険番号・受付番号はすべて架空。
 * 日付は見る日から数えて作る（期限の一覧がいつ見ても動くように）。
 */
function ks_demo_seed_run(PDO $db): void
{
    $D = fn(int $d) => date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days'));
    foreach (array('org_name' => 'くらげ解体工業株式会社（デモ・架空）', 'org_rep' => '水野 澄子（架空）', 'org_zip' => '000-0000', 'org_addr1' => '愛知県くらげ市（架空）', 'org_addr2' => '浜辺町1-2-3',
        'org_tel' => '000-000-0000', 'org_mail' => 'demo@example.com', 'org_permit' => '愛知県知事 許可（般-0）第00000号（架空）', 'org_demo_reg' => '', 'writer_name' => '浜田 航（架空）', 'writer_tel' => '000-000-0001', 'writer_mail' => 'demo@example.com', 'soon_days' => '14', 'rrs_spec' => '20260105') as $k => $v) ks_set($k, $v);

    $proj = function (array $v): int { return ks_insert('projects', $v + array('target' => '建築物', 'status' => '着工前', 'place_zip' => '000-0000', 'place_addr1' => '愛知県くらげ市（架空）', 'tokutei_use' => '有', 'labor_none' => 0)); };
    $survey = function (int $pid, array $v): void { ks_insert('surveys', $v + array('project_id' => $pid, 'method' => 'full')); };
    $mat = function (int $pid, array $v): int { static $n = 0; $n++; return ks_insert('materials', $v + array('project_id' => $pid, 'sort' => $n)); };

    // 見本の写真（イラスト・demo_seed/photos）を材料に付ける
    $photo = function (int $id, string $name): void {
        $from = __DIR__ . '/photos/' . $name . '.png'; $dir = ks_dir() . '/photos';
        if (!is_file($from)) return;
        if (!is_dir($dir)) mkdir($dir, 0700, true);
        if (copy($from, $dir . '/m_' . $id . '.png')) ks_update('materials', $id, array('photo' => 'm_' . $id . '.png'));
    };

    /* 1. 木造住宅の解体（80㎡以上・報告が要る・建リ法も要る・みなしと分析あり・まだ報告していない） */
    $p1 = $proj(array('name' => '（仮称）くらげ町二丁目 木造住宅解体工事（架空）', 'overview' => "木造2階建て住宅（延べ112.4㎡）の解体。\n屋根・外装・内装を手作業で取り外したあと、重機で取り壊す。", 'work_kind' => '解体', 'kodate' => 1,
        'place_addr2' => '二丁目4-5', 'start_on' => $D(28), 'end_on' => $D(67), 'asb_start_on' => $D(30), 'demo_area' => 112.4, 'built_on' => '1978-05-10', 'structure' => '01', 'fireproof' => '03', 'total_area' => 112.4, 'floors' => 2, 'basement' => 0,
        'client_name' => '海野 一郎（架空）', 'client_zip' => '000-0000', 'client_addr1' => '愛知県くらげ市（架空）', 'client_addr2' => '二丁目4-5', 'labor_no' => '23-1-01-900001-000', 'chief_name' => '浜田 航（架空）',
        'free_note' => '屋根用化粧スレート 石綿含有とみなす面積：約70㎡', 'r_contract' => '請負', 'r_explained_on' => $D(-6), 'r_chief' => '浜田 航（架空）', 'r_schedule' => '内装・設備の取り外し5日、屋根2日、上部構造の取り壊し10日、基礎5日',
        'r_survey' => '前面道路は幅員4m。隣家との間は1.2m。残存物品（家具類）は発注者が搬出済み。屋根に石綿含有とみなすスレート、1階台所の床に石綿を含むビニル床タイル。', 'r_measures' => '養生足場と防音シートを設置。残存物品の搬出を確認。石綿含有建材は先に手作業で取り外す。',
        'r_steps' => "①建築設備・内装材の取り外し（手作業）\n②屋根ふき材の取り外し（手作業）\n③外装材・上部構造部分の取り壊し（手作業と機械）\n④基礎・基礎ぐいの取り壊し（手作業と機械）", 'r_concrete' => 18.5, 'r_wood' => 21.0, 'r_parts' => '基礎（コンクリート）・柱梁と床組（木材）'));
    $survey($p1, array('surveyed_from' => $D(-14), 'surveyed_to' => $D(-14), 'finished_on' => $D(-9), 'surveyor_name' => '岩田 理沙（架空）', 'surveyor_cert' => '一般-0000-001（架空）', 'surveyor_org' => 'くらげ石綿講習センター（架空）', 'surveyor_class' => '01',
        'doc_result' => '新築時の確認申請図（昭和53年）と仕上表を確認。屋根・外壁・内装の仕上げ材の品名が分かった。', 'visual_result' => '屋根・外壁・各室の天井・壁・床を目視で確認。図面と違う箇所は無かった。', 'hard_to_see' => '',
        'analysis_done' => 1, 'analyst_name' => '石田 健（架空）', 'analyst_belong' => '株式会社くらげ分析センター（架空）', 'analyst_org' => 'くらげ分析技術講習会（架空）', 'analysis_spots' => "1階台所 床（試料A-1）\n外壁 サイディング（試料A-2）\n外壁 仕上塗材（試料A-3）", 'analysis_finished_on' => $D(-9)));
    $photo($mat($p1, array('part' => '屋根', 'kind' => 'yane_slate', 'name' => '化粧スレート', 'level' => '3', 'result' => '02', 'area' => 70, 'cutting' => '02', 'm_wet' => 1, 'm_mask' => 1, 'note' => '分析せず、石綿ありとみなす')), 'roof');
    $photo($mat($p1, array('part' => '1階 台所 床', 'kind' => 'vinyl', 'name' => 'ビニル床タイル', 'level' => '3', 'result' => '01', 'area' => 9, 'analyzed' => 1, 'sample_no' => 'A-1', 'analysis_lab' => '株式会社くらげ分析センター（架空）', 'analysis_method' => '分析機関の報告書のとおり', 'analysis_result' => '石綿含有（クリソタイル）', 'cutting' => '02', 'm_wet' => 1, 'm_mask' => 1)), 'floor');
    $photo($mat($p1, array('part' => '外壁', 'kind' => 'siding', 'name' => '窯業系サイディング', 'level' => '3', 'result' => '03', 'b_analysis' => 1, 'analyzed' => 1, 'sample_no' => 'A-2', 'analysis_lab' => '株式会社くらげ分析センター（架空）', 'analysis_method' => '分析機関の報告書のとおり', 'analysis_result' => '石綿含有なし')), 'siding');
    $mat($p1, array('part' => '外壁', 'kind' => 'shiage', 'name' => '吹付けタイル', 'level' => '', 'result' => '03', 'b_analysis' => 1, 'analyzed' => 1, 'sample_no' => 'A-3', 'analysis_lab' => '株式会社くらげ分析センター（架空）', 'analysis_method' => '分析機関の報告書のとおり', 'analysis_result' => '石綿含有なし'));
    $mat($p1, array('part' => '各室 壁・天井', 'kind' => 'sekko', 'name' => '石膏ボード', 'level' => '3', 'result' => '03', 'b_doc' => 1, 'b_visual' => 1, 'note' => '仕上表の品名と目視の表示で確認'));

    /* 2. RC 事務所ビルの改修（100万円以上・報告済み・吹付け材あり＝届出対象・計画届・作業開始が工事開始から14日以内） */
    $p2 = $proj(array('name' => '（仮称）くらげ駅前ビル 3階事務所 改修工事（架空）', 'overview' => "3階事務所の天井・床の張替えと空調機の入替え。\n機械室の梁の吹付け材を除去する。", 'work_kind' => '改修', 'status' => '着工前',
        'place_addr2' => '駅前一丁目1-1', 'start_on' => $D(22), 'end_on' => $D(60), 'asb_start_on' => $D(25), 'amount' => 4800000, 'built_on' => '1988-03-01', 'structure' => '02', 'fireproof' => '01', 'total_area' => 1450, 'floors' => 5, 'basement' => 1,
        'client_name' => 'くらげ駅前不動産株式会社（架空）', 'client_rep' => '波多野 一（架空）', 'client_zip' => '000-0000', 'client_addr1' => '愛知県くらげ市（架空）', 'client_addr2' => '駅前一丁目1-1', 'labor_no' => '23-1-01-900002-000', 'chief_name' => '浜田 航（架空）',
        'reported_on' => $D(-3), 'report_no' => 'DEMO-0002（架空）', 'free_note' => '機械室 梁 吹付け材 石綿含有面積：約38㎡'));
    $survey($p2, array('surveyed_from' => $D(-25), 'surveyed_to' => $D(-24), 'finished_on' => $D(-12), 'surveyor_name' => '岩田 理沙（架空）', 'surveyor_cert' => '特定-0000-002（架空）', 'surveyor_org' => 'くらげ石綿講習センター（架空）', 'surveyor_class' => '01 02',
        'doc_result' => '竣工図（昭和63年）・改修履歴（平成15年の天井改修）を確認。', 'visual_result' => '3階全室と機械室を目視。機械室の梁に吹付け材を確認。', 'hard_to_see' => '天井裏の一部（空調ダクトの裏）は今回は目視できない。天井を外したあとに確かめる。',
        'analysis_done' => 1, 'analyst_name' => '石田 健（架空）', 'analyst_belong' => '株式会社くらげ分析センター（架空）', 'analyst_org' => 'くらげ分析技術講習会（架空）', 'analysis_spots' => "機械室 梁 吹付け材（試料B-1）\n事務室 天井板（試料B-2）", 'analysis_finished_on' => $D(-12)));
    $photo($mat($p2, array('part' => '3階 機械室 梁', 'kind' => 'fukitsuke', 'name' => '吹付け材', 'level' => '1', 'result' => '01', 'area' => 38, 'analyzed' => 1, 'sample_no' => 'B-1', 'analysis_lab' => '株式会社くらげ分析センター（架空）', 'analysis_method' => '分析機関の報告書のとおり', 'analysis_result' => '石綿含有（アモサイト）', 'work_method' => '01', 'cutting' => '01', 'm_negative' => 1, 'm_wet' => 1, 'm_mask' => 1)), 'beam');
    $mat($p2, array('part' => '3階 事務室 天井', 'kind' => 'rockwool', 'name' => '岩綿吸音板', 'level' => '3', 'result' => '03', 'b_analysis' => 1, 'analyzed' => 1, 'sample_no' => 'B-2', 'analysis_lab' => '株式会社くらげ分析センター（架空）', 'analysis_method' => '分析機関の報告書のとおり', 'analysis_result' => '石綿含有なし'));
    $mat($p2, array('part' => '3階 事務室 床', 'kind' => 'vinyl', 'name' => 'ビニル床タイル（平成15年張替え）', 'level' => '3', 'result' => '03', 'b_maker' => 1, 'b_made' => 1, 'note' => '製造者の証明書あり'));
    $mat($p2, array('part' => '3階 天井裏（ダクトの裏）', 'kind' => 'other', 'name' => '（確かめていない）', 'result' => '', 'visual_hard' => 1));
    ks_insert('contractors', array('project_id' => $p2, 'name' => 'なみ設備工業株式会社（架空）', 'tel' => '000-000-0002', 'labor_no' => '23-1-01-900003-000', 'zip' => '000-0000', 'addr1' => '愛知県くらげ市（架空）', 'addr2' => '港町5-6', 'chief_name' => '小波 守（架空）'));

    /* 3. 店舗の内装改修（100万円未満＝報告の規模に当たらない・調査中の材料が残っている） */
    $p3 = $proj(array('name' => 'くらげ商店 店舗内装改修工事（架空）', 'overview' => '店舗の壁・天井の張替え。', 'work_kind' => '改修', 'status' => '調査中', 'place_addr2' => '商店街3-3', 'start_on' => $D(40), 'end_on' => $D(48), 'amount' => 650000,
        'built_on' => '1999-07-01', 'structure' => '03', 'fireproof' => '02', 'total_area' => 85, 'floors' => 1, 'client_name' => '有限会社くらげ商店（架空）', 'client_rep' => '浜野 三郎（架空）', 'labor_no' => '23-1-01-900004-000'));
    $survey($p3, array('surveyed_from' => $D(-2), 'surveyed_to' => $D(-2), 'finished_on' => '', 'surveyor_name' => '岩田 理沙（架空）', 'surveyor_cert' => '一般-0000-001（架空）', 'surveyor_org' => 'くらげ石綿講習センター（架空）', 'surveyor_class' => '01',
        'doc_result' => '内装の仕上表（平成11年）を確認。', 'visual_result' => '売場の壁・天井を目視。'));
    $mat($p3, array('part' => '売場 壁', 'kind' => 'sekko', 'name' => '石膏ボード', 'level' => '3', 'result' => '03', 'b_doc' => 1, 'b_made' => 1));
    $mat($p3, array('part' => '売場 天井', 'kind' => 'keical', 'name' => 'けい酸カルシウム板（品名不明）', 'level' => '3', 'result' => '', 'note' => '分析するか、ありとみなすかを発注者と相談中'));

    /* 4. 平成18年9月1日以降に着工した倉庫の解体（書面で着工日を確かめる方法・80㎡以上） */
    $p4 = $proj(array('name' => 'くらげ物流 第2倉庫 解体工事（架空）', 'overview' => '鉄骨造平屋建て倉庫（延べ420㎡）の解体。', 'work_kind' => '解体', 'place_addr2' => '港町9-1', 'start_on' => $D(56), 'end_on' => $D(90), 'demo_area' => 420,
        'built_on' => '2010-04-01', 'post2006_kind' => '01', 'structure' => '03', 'fireproof' => '03', 'total_area' => 420, 'floors' => 1, 'client_name' => 'くらげ物流株式会社（架空）', 'client_rep' => '潮田 四郎（架空）', 'client_zip' => '000-0000', 'client_addr1' => '愛知県くらげ市（架空）', 'client_addr2' => '港町9-1',
        'labor_no' => '23-1-01-900005-000', 'r_contract' => '請負'));
    $survey($p4, array('method' => 'date', 'surveyed_from' => $D(-4), 'surveyed_to' => $D(-4), 'finished_on' => $D(-4), 'surveyor_name' => '浜田 航（架空）', 'doc_result' => '建築確認済証と検査済証で、新築工事の着工日（平成22年4月1日）を確認。'));

    /* 5. 物置の解体（80㎡未満＝報告・建リ法とも当たらない。みなし含有あり） */
    $p5 = $proj(array('name' => '海野様邸 物置 解体工事（架空）', 'overview' => '木造の物置（24㎡）の解体。', 'work_kind' => '解体', 'place_addr2' => '二丁目4-5', 'start_on' => $D(12), 'end_on' => $D(13), 'demo_area' => 24, 'built_on' => '1985-06-01', 'structure' => '01', 'fireproof' => '03', 'total_area' => 24, 'floors' => 1,
        'client_name' => '海野 一郎（架空）', 'labor_none' => 1));
    $survey($p5, array('surveyed_from' => $D(-7), 'surveyed_to' => $D(-7), 'finished_on' => $D(-7), 'surveyor_name' => '岩田 理沙（架空）', 'surveyor_cert' => '一般-0000-001（架空）', 'surveyor_org' => 'くらげ石綿講習センター（架空）', 'surveyor_class' => '01', 'doc_none' => 1, 'visual_result' => '屋根の波板と、壁の板を目視。'));
    $mat($p5, array('part' => '屋根', 'kind' => 'namiita', 'name' => '波形スレート', 'level' => '3', 'result' => '02', 'area' => 26, 'cutting' => '02', 'm_wet' => 1, 'm_mask' => 1));
    $mat($p5, array('part' => '壁', 'kind' => 'other', 'name' => '木の板', 'result' => '03', 'b_visual' => 1));
}
