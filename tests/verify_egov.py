#!/usr/bin/env python3
"""一次情報との突き合わせ：ksekimen_seido.php の数と決まりが頼っている条文を e-Gov 法令API v2 から取り、言葉と版を確かめる。
  python3 tests/verify_egov.py          （取ったものは outputs/egov/ に置く。--cache で手元のものを使う）
版（law_revision_id）が ksekimen_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
"""
import base64
import json
import pathlib
import re
import sys
import urllib.request
import xml.etree.ElementTree as ET

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"; OUT.mkdir(parents=True, exist_ok=True)
CACHE = "--cache" in sys.argv
SEIDO = (ROOT / "public" / "ksekimen_seido.php").read_text(encoding="utf-8")
errors, n = [], [0]


def load(law_id):
    f = OUT / f"{law_id}.json"
    if not (CACHE and f.exists()):
        req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "ksekimen-verify/0.1"})
        f.write_bytes(urllib.request.urlopen(req, timeout=60).read())
    d = json.loads(f.read_text(encoding="utf-8"))
    return d["revision_info"]["law_revision_id"], ET.fromstring(base64.b64decode(d["law_full_text"]))


def text(e):
    out = []
    def walk(x):
        if x.tag == "Rt":
            return
        if x.text: out.append(x.text)
        for c in x: walk(c)
        if x.tail and x is not e: out.append(x.tail)
    walk(e)
    return re.sub(r"\s+", "", "".join(out))


def art(root, num):
    for a in root.find(".//MainProvision").iter("Article"):
        if a.get("Num") == num:
            return text(a)
    return ""


def suppl(root, amend_num):
    """附則（改正法令番号 AmendLawNum を含むもの）の本文。"""
    for s in root.iter("SupplProvision"):
        if amend_num in (s.get("AmendLawNum") or ""):
            return text(s)
    return ""


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        errors.append(what)


def seido_ver(key):
    m = re.search(r"'" + key + r"'\s*=>\s*array\([^)]*'ver'\s*=>\s*'([^']+)'", SEIDO)
    return m.group(1) if m else ""


def has(t, *words):
    return all(w in t for w in words)


LAWS = {
    "sekimen": "417M60000100021", "taiki": "343AC0000000097", "taikirei": "343CO0000000329", "taikisoku": "346M50000500001",
    "anei": "347AC0000000057", "aneisoku": "347M50002000032", "recycle": "412AC0000000104", "recyclerei": "412CO0000000495",
    "recyclesoku": "414M60001800001", "bunbetsu": "414M60000800017",
}
R = {}
for k, i in LAWS.items():
    rev, root = load(i); R[k] = root
    check(f"版 {k}: {rev}", rev == seido_ver(k))

print("■ 石綿障害予防規則")
a = art(R["sekimen"], "3")
check("第3条 事前調査（設計図書等の文書・目視）", has(a, "設計図書等の文書", "目視"))
check("第3条第3項第3号 着工日等が平成十八年九月一日以降・設計図書等の文書で確認", has(a, "平成十八年九月一日以降である解体等対象建築物等", "当該着工日等を設計図書等の文書で確認する方法"))
check("第3条第4項 厚生労働大臣が定める者", has(a, "厚生労働大臣が定める者"))
check("第3条第5項 分析調査・みなす", has(a, "分析", "みなして"))
check("第3条第7項 記録を作成し、三年間保存", has(a, "三年間保存"))
check("第3条第8項 見やすい箇所に掲示", has(a, "見やすい箇所に掲示"))
check("第3条 調査終了日", has(a, "調査終了日"))
a = art(R["sekimen"], "4_2")
check("第4条の2 床面積の合計が八十平方メートル以上", has(a, "床面積の合計が八十平方メートル以上"))
check("第4条の2 請負代金の額が百万円以上", has(a, "百万円以上"))
check("第4条の2 電子情報処理組織", has(a, "電子情報処理組織"))
check("第4条の2 あらかじめ", has(a, "あらかじめ"))
check("第4条の2第4項 一の契約で請け負ったものとみなす", has(a, "一の契約で請け負ったものとみなして"))
check("第4条の2第5項 請け負わせている事業者が作業の全部について報告", has(a, "工事の一部を請負人に請け負わせている事業者", "当該仕事の作業の全部について"))
a = suppl(R["sekimen"], "令和二年七月一日厚生労働省令第一三四号")
check("令和2年厚労省令第134号 附則：第4条の2 は令和四年四月一日", has(a, "石綿障害予防規則第四条の二の改正規定", "令和四年四月一日"))
check("令和2年厚労省令第134号 附則：第二条及び第六条の規定は令和五年十月一日（調査者の要件）", has(a, "第二条及び第六条の規定令和五年十月一日"))
check("令和2年厚労省令第134号 附則第2条第4項：第4条の2は第二号施行日（令和4年4月1日）前に開始される工事には適用しない", has(a, "新石綿則第四条の二第一項各号に掲げる工事であって、前条第二号に掲げる規定の施行の日", "前に開始されるものについては、新石綿則第四条の二の規定は適用しない") and "2022-04-01" in SEIDO)
a = art(R["sekimen"], "5")
check("第5条 作業の届出（あらかじめ）", has(a, "あらかじめ", "労働基準監督署長"))

print("■ 大気汚染防止法・施行令・施行規則")
a = art(R["taiki"], "18_15")
check("第18条の15 発注者に対し…書面を交付して説明", has(a, "書面を交付して説明"))
check("第18条の15 記録を作成し…保存", has(a, "記録を作成し"))
check("第18条の15 公衆に見やすいように掲示", has(a, "公衆に見やすいように掲示"))
check("第18条の15 都道府県知事に報告", has(a, "都道府県知事に報告"))
a = art(R["taiki"], "18_17")
check("第18条の17 十四日前までに…届け出", has(a, "十四日前までに"))
a = art(R["taikirei"], "10_2")
check("施行令第10条の2 吹付け石綿・断熱材・保温材・耐火被覆材", has(a, "吹付け石綿", "断熱材", "保温材", "耐火被覆材"))
for num, words in (("16_5", ("設計図書",)), ("16_6", ("説明",)), ("16_8", ("三年間保存",)), ("16_9", ("長さ四十二・〇センチメートル、幅二十九・七センチメートル以上",)), ("16_11", ("八十平方メートル以上", "百万円以上"))):
    a = art(R["taikisoku"], num)
    check(f"施行規則第{num.replace('_', '条の')} " + "・".join(words), has(a, *words))

print("■ 労働安全衛生法・規則")
a = art(R["anei"], "88")
check("安衛法第88条 仕事の開始の日の十四日前までに", has(a, "十四日前までに"))
a = art(R["aneisoku"], "90")
check("安衛則第90条第5号の2 吹き付けられている石綿等", has(a, "吹き付けられている石綿等"))
check("安衛則第90条第5号の3 保温材・耐火被覆材", has(a, "保温材", "耐火被覆材"))

print("■ 建設リサイクル法・施行令・施行規則・分別解体等省令")
a = art(R["recycle"], "9"); check("法第9条 分別解体等をしなければならない", has(a, "分別解体等をしなければならない"))
a = art(R["recycle"], "10"); check("法第10条 工事に着手する日の七日前までに", has(a, "七日前までに"))
a = art(R["recycle"], "12"); check("法第12条 書面を交付して説明", has(a, "書面を交付して説明"))
a = art(R["recyclerei"], "2")
check("施行令第2条 八十平方メートル・五百平方メートル", has(a, "八十平方メートル", "五百平方メートル"))
check("施行令第2条 一億円・五百万円", has(a, "一億円", "五百万円"))
a = art(R["recyclerei"], "9"); check("施行令第9条 建築主事を置く市町村…法第十条第一項", has(a, "建築主事を置く市町村", "法第十条第一項"))
a = art(R["recyclesoku"], "2"); check("施行規則第2条 分別解体等の計画", has(a, "分別解体等の計画"))
a = art(R["bunbetsu"], "2"); check("分別解体等省令第2条 法第10条第1項第6号の事項（商号・名称又は氏名及び住所）", has(a, "法第十条第一項第六号", "商号、名称又は氏名及び住所"))

print("■ 報告システムの資料（URL が開けるか）")
for const in ("KS_RRS_TOP", "KS_RRS_CSV_SPEC", "KS_RRS_CSV_SPEC_2027", "KS_RRS_FAQ", "KS_KOKUJI_276"):
    m = re.search(r"const " + const + r" = '([^']+)'", SEIDO)
    url = m.group(1) if m else ""
    try:
        with urllib.request.urlopen(urllib.request.Request(url, headers={"User-Agent": "ksekimen-verify/0.1"}), timeout=30) as r:
            ct = r.headers.get("Content-Type", ""); st = r.status
        want = "html" if const == "KS_RRS_TOP" else ("sheet" if const == "KS_RRS_FAQ" else "pdf")
        check(f"{const} {url} → {st} {ct}", st == 200 and want in ct)
    except Exception as e:
        check(f"{const} {url} → {e}", False)

print("\n確かめた数: %d  違い: %s" % (n[0], "・".join(errors) if errors else "なし"))
sys.exit(1 if errors else 0)
