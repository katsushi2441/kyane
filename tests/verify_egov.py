#!/usr/bin/env python3
"""一次情報との突き合わせ：kyane_seido.php の決まりの文を、e-Gov 法令API v2 の条文と版、国土交通省・総務省・国民生活センターの公表物で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （取り直して outputs/ に置く。pdftotext が要る）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kyane_seido.php と違えば NG にする（条文を読み直して、seido と data/NOTICE.md を直す）。"""
import html
import json
import pathlib
import re
import subprocess
import sys
import unicodedata
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import fetch_all  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"; GOV = ROOT / "outputs" / "gov"; GOV.mkdir(parents=True, exist_ok=True)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kyane_seido.php") + "'; echo json_encode(array('laws' => ky_laws(), 'src' => ky_sources(), 'rules' => ky_rule_rows(), 'items' => ky_items()), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); bad, n = [], [0]
FILES = {k: S["src"][i][1] for i, k in enumerate(("hou.html", "teiki.html", "ir.pdf", "mokushi.pdf", "kizon.pdf", "soumu.pdf", "kokusen.html"))}
if "--cache" not in sys.argv:
    fetch_all([x["id"] for x in S["laws"]])
    for f, u in FILES.items():
        req = urllib.request.Request(u, headers={"User-Agent": "Mozilla/5.0 (law verify)"})
        (GOV / f).write_bytes(urllib.request.urlopen(req, timeout=90).read())


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def has(what, text, *words):
    miss = [w for w in words if unicodedata.normalize("NFKC", w) not in text]
    check(what + (f"（無い: {miss}）" if miss else ""), not miss)


def flat(f):
    if f.endswith(".pdf"):
        s = subprocess.run(["pdftotext", "-layout", str(GOV / f), "-"], capture_output=True, check=True).stdout.decode("utf-8", "replace")
        s = re.sub(r"\n\s*-?\s*\d+\s*-?\s*\n", "\n", unicodedata.normalize("NFKC", s).replace("\f", "\n"))   # ページの番号
    else:
        b = (GOV / f).read_bytes(); m = re.search(rb"charset=[\"']?([\w-]+)", b[:3000]); s = unicodedata.normalize("NFKC", html.unescape(re.sub(r"<[^>]*>", "", b.decode(m[1].decode() if m else "utf-8", "replace"))))
    return re.sub(r"\s+", "", s)


print("■ 法令の版（e-Gov）")
R = {}
for x in S["laws"]:
    d, r = load(EG / f"{x['id']}.json"); R[x["id"]] = r; i = d["revision_info"]
    check(f"{x['name']} の版が {x['ver']}・いま施行されている", i["law_revision_id"] == x["ver"] and i.get("current_revision_status") == "CurrentEnforced")


def art(law, num):
    a = article(R[law], num); return unicodedata.normalize("NFKC", re.sub(r"\s+", "", txt(a))) if a is not None else ""


print("■ 条文")
KO, KR, KM, KK, KS, MP, KU, TS, KG, GR, AK, KJ = (x["id"] for x in S["laws"])
has("航空法 第2条第22項・規則 第5条の2 100g未満は除く", art(KO, "2") + art(KR, "5_2"), "無人航空機", "重量が百グラム未満のもの")
has("航空法 第132条の2 登録", art(KO, "132_2"), "登録を受けたものでなければ")
has("同 第132条の85 飛行禁止の空域", art(KO, "132_85"), "人又は家屋の密集している地域の上空", "航空機の航行の安全に影響を及ぼすおそれ", "許可", "係留する")
has("同 規則 第236条の71 150m・緊急用務空域", art(KR, "236_71"), "百五十メートル以上の高さの空域", "緊急")
has("同 第132条の86 飛行の方法", art(KO, "132_86"), "日出から日没まで", "目視により常時監視", "国土交通省令で定める距離を保つて", "多数の者の集合する催し", "物件を投下しない", "承認")
has("同 規則 第236条の79 30m", art(KR, "236_79"), "三十メートル")
has("同 第132条の87 特定飛行", art(KO, "132_87"), "特定飛行")
has("同 規則 第236条の77 飛ばす前の確認", art(KR, "236_77"), "空域及びその周囲の状況", "気象情報", "バッテリーの残量", "リモートID機能", "外部点検及び作動点検")
has("同 第132条の88 飛行計画の通報", art(KO, "132_88"), "特定飛行を行う場合には、あらかじめ", "飛行計画を国土交通大臣に通報しなければならない")
has("同 規則 第236条の83 通報の事項", art(KR, "236_83"), "高度", "飛行計画")
has("同 第132条の89 飛行日誌", art(KO, "132_89"), "飛行日誌を備えなければならない", "遅滞なく飛行日誌に")
has("同 規則 第236条の84 3つの記録", art(KR, "236_84"), "飛行記録、日常点検記録及び点検整備記録")
has("同 第132条の90 事故のとき", art(KO, "132_90"), "人の死傷又は物件の損壊", "負傷者を救護", "国土交通大臣に報告しなければならない")
has("同 第132条の91・規則 第236条の86", art(KO, "132_91") + art(KR, "236_86"), "おそれがあると認められる", "制御が不能", "発火した事態(飛行中に発生したものに限る。)")
has("小型無人機等飛行禁止法 第10条", art(KM, "10"), "対象施設周辺地域の上空において、小型無人機等の飛行を行ってはならない", "同意を得た者", "あらかじめ", "通報しなければならない")
has("建築基準法 第8条・第12条第1項", art(KK, "8") + art(KK, "12"), "常時適法な状態に維持するように努めなければならない", "一級建築士若しくは二級建築士又は建築物調査員資格者証", "特定行政庁に報告しなければならない")
has("同 規則 第5条 おおむね6月から3年", art(KS, "5"), "おおむね六月から三年までの間隔をおいて特定行政庁が定める時期")
has("民法 第207条・第717条", art(MP, "207") + art(MP, "717"), "土地の上下に及ぶ", "占有者は、被害者に対してその損害を賠償する責任を負う", "所有者がその損害を賠償しなければならない")
has("区分所有法 第18条", art(KU, "18"), "集会の決議で決する", "保存行為は、各共有者がすることができる", "規約で別段の定め")
has("特定商取引法 第3条・第3条の2", art(TS, "3") + art(TS, "3_2"), "その勧誘に先立つて", "勧誘をする目的である旨", "締結しない旨の意思を表示した者に対し", "勧誘をしてはならない")
has("同 第4条〜第6条・第9条", art(TS, "4") + art(TS, "5") + art(TS, "6") + art(TS, "9"), "書面", "不実のことを告げる行為をしてはならない", "故意に事実を告げない行為", "威迫して困惑させ", "八日を経過した")
has("建設業法 第3条・令 第1条の2 500万円", art(KG, "3") + art(GR, "1_2"), "軽微な建設工事のみを請け負うことを営業とする者", "五百万円", "に満たない工事", "建築一式工事")
has("安衛則 第518条・第519条・第521条", art(AK, "518") + art(AK, "519") + art(AK, "521"), "高さが二メートル以上の箇所", "作業床を設けなければならない", "要求性能墜落制止用器具")
has("個人情報保護法 第2条・第21条", art(KJ, "2") + art(KJ, "21"), "特定の個人を識別することができる", "利用目的を、本人に通知し、又は公表しなければならない")

print("■ 公表物"); T = {k: flat(k) for k in FILES}
has("定期報告の案内（国土交通省）", T["hou.html"], "定期報告", "特定行政庁")
has("外壁のタイル等の調査の案内", T["teiki.html"], "手の届く範囲の打診等に加え", "おおむね10年に一度", "落下により歩行者等に危害を加えるおそれのある部分の全面的な打診等", "無人航空機による赤外線調査", "同等以上の精度")
has("赤外線調査のガイドライン", T["ir.pdf"], "打診との併用の必要性", "適用条件", "1級建築士もしくは2級建築士又は建築物調査員資格者証")
has("目視に類する方法（事務連絡）", T["mokushi.pdf"], "目視又はこれに類する方法", "令和7年7月1日施行", "可視カメラ", "双眼鏡")
has("既存住宅状況調査方法基準の解説", T["kizon.pdf"], "ひび割れ", "欠損", "防水層", "軒裏", "シーリング", "水切り金物等の不具合", "既存住宅状況調査技術者")
has("総務省のガイドライン", T["soumu.pdf"], "住宅地にカメラを向けないようにする", "ナンバープレート", "表札", "ぼかし")
has("国民生活センター", T["kokusen.html"], "ドローンで撮影したという写真を見せられ契約したが解約したい", "突然訪問してきた業者には安易に点検させない", "すぐに契約せず", "保険金を利用できる")
print("■ 書き出し"); doc = (ROOT / "docs" / "03_sources.md").read_text(encoding="utf-8")
check("docs/03_sources.md が画面の決まり・版・出どころと同じ", all(w in doc for w in [r[1] for r in S["rules"]] + [x["ver"] for x in S["laws"]] + [x[1] for x in S["src"]]))
print(f"\n{'NG ' + str(len(bad)) if bad else 'OK'}（{n[0]} 件）")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
