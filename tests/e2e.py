#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本5件）→ 工事を足す（80㎡の解体＝報告が要る／79.9㎡＝当たらない）→ 事前調査 → 部位・建材（写真つき）
  → 報告システムの転記画面と一括申請 CSV（Shift_JIS・項目の数）→ 建設リサイクル法 → 期限 → 全部の印刷（スクリーンショットと PDF）
  → CSV → スマホ幅（横にはみ出さない）→ デモでは AI の窓口が閉じている
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン → noindex → AI の窓口（?api=mcp）を合言葉あり・なしで
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18402/ksekimen.php --plain http://127.0.0.1:18403/ksekimen.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
from urllib.parse import urljoin
import pathlib
import re
import sys
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18402/ksekimen.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("document.scrollingElement.scrollWidth <= window.innerWidth + 1")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KSEKIMEN-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def png(path):
    """部位の写真の代わりに、小さな PNG を作る（Pillow）。"""
    from PIL import Image, ImageDraw
    im = Image.new("RGB", (480, 320), (245, 233, 220)); d = ImageDraw.Draw(im)
    d.rectangle([20, 20, 460, 300], outline=(138, 75, 18), width=8); d.line([20, 160, 460, 160], fill=(138, 75, 18), width=4)
    im.save(path)


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True, user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser")
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl_bytes(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_bytes(), d.value.suggested_filename

    def body():
        return page.inner_text("body")

    def shot(name, full=True):
        page.screenshot(path=str(SHOTS / f"{name}.png"), full_page=full)

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名がアスベスト事前調査で始まる", page.title().startswith("アスベスト事前調査"), True)
    check("題名に石綿事前調査結果報告システム", "石綿事前調査結果報告システム" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("canonical", page.locator('link[rel="canonical"]').get_attribute("href"), "https://proto.exbridge.jp/ksekimen/")
    check("OGP 画像の名前", page.locator('meta[property="og:image"]').get_attribute("content"), "https://proto.exbridge.jp/ksekimen/ksekimen-ogp.png")
    check("OGP 画像を置いている（手元）", page.request.get(LP + "ksekimen-ogp.png").status, 200)
    ld = json.loads(page.locator('script[type="application/ld+json"]').inner_text())
    check("JSON-LD に FAQPage", any(g.get("@type") == "FAQPage" for g in ld["@graph"]), True)
    t = body()
    # proto.exbridge.jp の共通の誘導枠（販売代理店の募集「登録無料」）は製品の文ではないので除く
    check("「無料」と書いていない", "無料" in t.replace("登録無料", ""), False)
    check("「道具」と書いていない", "道具" in t, False)
    check("報告システムへ送らないと書いてある", "報告システムへは送りません" in t, True)
    check("CSV の取り込みは未確認と書いてある", "未確認" in t, True)
    check("Xで共有", page.locator("a.xb").count(), 1)
    shot("01_lp")

    print("■ ホーム（見本5件）")
    page.click("text=デモを開く")
    page.wait_for_load_state()
    t = body()
    check("デモは noindex でない", page.locator('meta[name="robots"][content*="noindex"]').count(), 0)
    check("見本の工事が5件", page.locator('a[href*="p=project&id="]').count() >= 5, True)
    check("目安・最終判断の但し書き", "最終判断" in t, True)
    check("Kurage のマスコット", page.locator("a.brand img").count(), 1)
    nw, nh = page.evaluate("(() => { const i = document.querySelector('a.brand img'); return [i.naturalWidth, i.naturalHeight]; })()")
    w, h = page.evaluate("(() => { const r = document.querySelector('a.brand img').getBoundingClientRect(); return [r.width, r.height]; })()")
    check("マスコットの縦横比を変えていない（object-fit:contain）", page.evaluate("getComputedStyle(document.querySelector('a.brand img')).objectFit"), "contain")
    print(f"     マスコット 元 {nw}x{nh} 枠 {w:.0f}x{h:.0f}")
    shot("02_home")

    print("■ 見本の工事")
    page.goto(URL + "?p=project&id=1"); t = body()
    check("住宅解体：報告が要る", "事前調査結果の報告：要る（目安）" in t, True)
    check("住宅解体：建設リサイクル法の届出が要る", "建設リサイクル法の届出：要る（目安）" in t, True)
    check("見本の写真（イラスト）が出る", page.locator("img.thumb").count(), 3)
    shot("03_project_house")
    page.goto(URL + "?p=project&id=2"); t = body()
    check("ビル改修：届出対象特定工事の材料", "届出対象特定工事" in t, True)
    check("ビル改修：労基署への計画の届出", "労基署への計画の届出" in t, True)
    shot("04_project_building")
    page.goto(URL + "?p=project&id=3"); t = body()
    check("店舗改修（65万円）：報告は当たらない", "事前調査結果の報告：当たらない（目安）" in t, True)
    page.goto(URL + "?p=project&id=4"); t = body()
    check("倉庫（平成22年着工）：平成18年9月1日以降の扱い", "平成18年9月1日" in t, True)

    print("■ 工事を足す（80㎡の解体）")
    page.goto(URL + "?p=project_edit")
    page.fill('[name="name"]', "試験 80㎡ 解体工事")
    page.fill('[name="overview"]', "木造平屋の解体。\n手作業で内装を外してから重機で取り壊す。")
    page.select_option('[name="target"]', "建築物"); page.select_option('[name="work_kind"]', "解体")
    page.fill('[name="place_addr1"]', "愛知県名古屋市中区"); page.fill('[name="place_addr2"]', "試験町1-1")
    page.fill('[name="demo_area"]', "80"); page.fill('[name="start_on"]', "2027-03-01"); page.fill('[name="end_on"]', "2027-03-20")
    page.fill('[name="built_on"]', "昭和55年4月1日"); page.select_option('[name="structure"]', "01"); page.select_option('[name="fireproof"]', "03")
    page.fill('[name="labor_no"]', "23-1-01-123456-000")
    page.locator("form button").first.click(); page.wait_for_load_state()
    m = re.search(r"[?&]id=(\d+)", page.url); pid = int(m.group(1)) if m else 0
    t = body()
    check("登録できて工事の画面へ", pid > 5, True)
    check("80㎡ は報告が要る", "事前調査結果の報告：要る（目安）" in t, True)
    check("和暦の着工日を読めた", "1980" in t or "昭和55年4月1日" in t, True)
    page.goto(URL + f"?p=project_edit&id={pid}"); page.fill('[name="demo_area"]', "79.9"); page.locator("form button").first.click(); page.wait_for_load_state()
    check("79.9㎡ は報告が当たらない", "事前調査結果の報告：当たらない（目安）" in body(), True)
    page.goto(URL + f"?p=project_edit&id={pid}"); page.fill('[name="demo_area"]', "80"); page.locator("form button").first.click(); page.wait_for_load_state()

    print("■ 事前調査")
    page.goto(URL + f"?p=survey_edit&id={pid}")
    page.select_option('[name="method"]', "full")
    page.fill('[name="surveyed_from"]', "2026-12-01"); page.fill('[name="surveyed_to"]', "2026-12-02"); page.fill('[name="finished_on"]', "2026-12-02")
    page.fill('[name="surveyor_name"]', "試験 調査（架空）"); page.fill('[name="surveyor_cert"]', "第T-0001号"); page.fill('[name="surveyor_org"]', "架空の講習機関")
    page.locator('[name="surveyor_class[]"]').first.check()
    shot("05_survey_edit")
    page.locator("form button").first.click(); page.wait_for_load_state()
    check("事前調査を保存して工事の画面へ", f"id={pid}" in page.url and "p=project" in page.url, True)

    print("■ 部位・建材（写真つき）")
    photo = ROOT / "outputs" / "test_photo.png"; png(photo)
    page.goto(URL + f"?p=material_edit&project={pid}")
    page.fill('[name="part"]', "1階 台所 床"); page.select_option('[name="kind"]', "vinyl"); page.fill('[name="name"]', "ビニル床タイル")
    page.select_option('[name="result"]', "01"); page.check('[name="b_analysis"]'); page.check('[name="analyzed"]')
    page.fill('[name="analysis_lab"]', "架空分析センター"); page.fill('[name="analysis_method"]', "JIS A 1481-1"); page.fill('[name="analysis_result"]', "クリソタイル 含有")
    page.select_option('[name="work_method"]', "01"); page.select_option('[name="cutting"]', "02"); page.check('[name="m_wet"]')
    page.set_input_files('[name="photo"]', str(photo))
    shot("06_material_edit")
    page.click('button[name="again"]'); page.wait_for_load_state()
    check("「続けて足す」で次の入力へ", "p=material_edit" in page.url, True)
    page.fill('[name="part"]', "外壁"); page.select_option('[name="kind"]', "siding"); page.select_option('[name="result"]', "03")
    page.check('[name="b_doc"]'); page.check('[name="b_visual"]')
    page.locator("form button:not([name])").first.click(); page.wait_for_load_state()
    t = body()
    check("材料が2件", page.locator('a[href*="p=material_edit&id="]').count(), 2)
    check("写真が出る", page.locator("img.thumb").count(), 1)
    src = page.locator("img.thumb").first.get_attribute("src")
    check("写真を読める", page.request.get(urljoin(page.url, src)).status, 200)
    shot("07_project_new")

    print("■ 報告システムの転記画面と一括申請 CSV")
    page.goto(URL + f"?p=rrs&id={pid}"); t = body()
    check("転記画面に「送信はしません」の旨", "送" in t and "API" in t, True)
    check("転記画面に工事の名称", "試験 80㎡ 解体工事" in t, True)
    shot("08_rrs")
    raw, fname = dl_bytes(URL + f"?p=csv&t=rrs_bulk&id={pid}")
    check("CSV のファイル名が .csv", fname.endswith(".csv"), True)
    try:
        raw.decode("utf-8"); utf8 = True
    except UnicodeDecodeError:
        utf8 = False
    check("CSV は UTF-8 ではない（Shift_JIS）", utf8, False)
    txt = raw.decode("cp932")
    check("CSV は CRLF で1行", txt.count("\r\n"), 1)
    check("項目の数 301＋0＋5", len(txt.rstrip("\r\n").split(",")), 306)
    cols = txt.rstrip("\r\n").split(",")
    check("項番1 シート名（全角／半角のまま）", cols[0], "試験 80㎡ 解体工事")
    check("項番32 工事の名称（全角）", cols[31], "試験　８０㎡　解体工事")
    check("項番33 概要の改行は CRLF の文字", "CRLF" in cols[32], True)
    check("項番59 床面積", cols[58], "80")
    check("項番237 ビニル床タイル＝有", cols[236], "01")
    check("項番250 窯業系サイディング＝無", cols[249], "03")
    raw, _ = dl_bytes(URL + "?p=csv&t=rrs_bulk")
    check("報告がまだの工事まとめての CSV は2行以上", raw.decode("cp932").count("\r\n") >= 2, True)
    raw, _ = dl_bytes(URL + f"?p=csv&t=rrs_list&id={pid}")
    check("転記の一覧 CSV に「項番」", "項番" in raw.decode("utf-8-sig"), True)
    page.goto(URL + "?p=rrs&id=2"); shot("09_rrs_building")

    print("■ 建設リサイクル法・期限・決まり・設定")
    page.goto(URL + "?p=recycle&id=1"); t = body()
    check("建リ法：届出の項目", "分別解体等の計画" in t or "工程" in t, True)
    check("建リ法：様式の写しではない旨", "様式" in t, True)
    shot("10_recycle")
    page.goto(URL + "?p=due"); t = body()
    check("期限：報告", "事前調査結果の報告" in t, True)
    check("期限：記録の保存", "保存" in t, True)
    shot("11_due")
    page.goto(URL + "?p=rules"); check("決まり：e-Gov の版", "e-Gov" in body(), True); shot("12_rules")
    page.goto(URL + "?p=settings"); shot("13_settings")
    for tname in ("projects", "due", "materials"):
        raw, _ = dl_bytes(URL + f"?p=csv&t={tname}" + ("&id=1" if tname == "materials" else ""))
        check(f"CSV {tname} を読める", len(raw.decode("utf-8-sig").splitlines()) >= 2, True)

    print("■ 印刷（スクリーンショットと PDF）")
    for pp, forms in ((1, ("sign", "record", "setsumei", "rrs", "recycle")), (2, ("sign", "record", "setsumei")), (pid, ("record",))):
        for f in forms:
            r = page.goto(URL + f"?p=print&f={f}&id={pp}")
            check(f"印刷 {f}（工事{pp}）200", r.status, 200)
            name = f"print_{pp if pp <= 5 else 'new'}_{f}"
            page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True)
            page.emulate_media(media="print")
            page.pdf(path=str(PRINT / f"{name}.pdf"), prefer_css_page_size=True, print_background=True)
            page.emulate_media(media="screen")
    page.goto(URL + "?p=print&f=sign&id=2")
    check("掲示に元請の名称", "くらげ解体工業株式会社（デモ・架空）" in body(), True)

    print("■ スマホ幅")
    mob = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", is_mobile=True, user_agent="Mozilla/5.0 (iPhone) Mobile e2e-browser",
                        storage_state=ctx.storage_state())
    mp = mob.new_page()
    for name, u in (("lp", LP), ("home", URL), ("project", URL + "?p=project&id=2"), ("material", URL + f"?p=material_edit&project={pid}"),
                    ("survey", URL + "?p=survey_edit&id=1"), ("rrs", URL + "?p=rrs&id=1"), ("recycle", URL + "?p=recycle&id=1"), ("due", URL + "?p=due")):
        mp.goto(u)
        check(f"スマホ {name} 横にはみ出さない", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"m_{name}.png"), full_page=True)
    mob.close()

    print("■ デモでは AI の窓口が閉じている")
    st, _ = mcp(URL, "testtoken123", "projects")
    check("デモの窓口は 404", st, 404)

    if PLAIN:
        print("■ 普通の置き場（合言葉・noindex・AI の窓口）")
        c2 = b.new_context(locale="ja-JP"); p2 = c2.new_page()
        p2.goto(PLAIN)
        check("合言葉の画面", p2.locator('[name="pass"]').count(), 1)
        check("noindex", p2.locator('meta[name="robots"]').get_attribute("content"), "noindex")
        p2.fill('[name="pass"]', "wrong"); p2.locator("form button").click(); p2.wait_for_load_state()
        check("違う合言葉では入れない", p2.locator('[name="pass"]').count(), 1)
        p2.fill('[name="pass"]', "localtest"); p2.locator("form button").click(); p2.wait_for_load_state()
        check("合言葉で入れる", p2.locator('[name="pass"]').count(), 0)
        check("普通の置き場には見本が入らない", p2.locator('a[href*="p=project&id="]').count(), 0)
        p2.screenshot(path=str(SHOTS / "20_plain_home.png"), full_page=True)
        st, j = mcp(PLAIN, "", "projects")
        check("合言葉なしは 401", st, 401)
        st, j = mcp(PLAIN, "testtoken123", "projects")
        check("合言葉ありで工事の一覧", (st, j.get("ok"), isinstance(j.get("result", {}).get("projects"), list)), (200, True, True))
        st, j = mcp(PLAIN, "testtoken123", "delete")
        check("知らない cmd は 400", st, 400)
        c2.close()

    b.close()

print(f"\n確かめた数: {n[0]}  違い: " + ("・".join(errors) if errors else "なし"))
sys.exit(1 if errors else 0)
