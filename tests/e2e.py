#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・Pillow・/usr/bin/python3）。どちらか片方だけでもよい。関係しない部分は並べて流す（合わせて1分ほど）。
  tests/serve_local.sh 18407          （普通の置き場。同じホストに a/・b/・c/ の3つ。最初の登録の合言葉 setup-a、AI の窓口 testtoken-a）
  tests/serve_local.sh 18409 demo     （デモの置き場。見本が入る。リポジトリだけ）
  /usr/bin/python3 tests/e2e.py --plain http://127.0.0.1:18407 --demo http://127.0.0.1:18409
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。もう一度流すときは serve_local.sh からやり直す（入れたデータと、間違いの数えが残るため）。"""
import argparse
import concurrent.futures as cf
import datetime
import io
import json
import os
import pathlib
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile

from PIL import Image
from playwright.sync_api import TimeoutError, sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
ap = argparse.ArgumentParser(); ap.add_argument("--plain"); ap.add_argument("--demo"); ap.add_argument("--part"); A = ap.parse_args()
SHOTS = ROOT / "outputs" / "shots"; PRINT = ROOT / "outputs" / "print"; TMP = ROOT / "outputs" / "e2e_tmp"
for d in (SHOTS, PRINT, TMP):
    d.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]
UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser"
TODAY = datetime.date.today(); D = lambda k: (TODAY + datetime.timedelta(days=k)).isoformat()


def check(what, got, want=True):
    n[0] += 1; ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}" + ("" if ok else f": {got!r}（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("""() => { const w = window.innerWidth; if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll') && e.getBoundingClientRect().right > w + 2); }""")


def whole(page):
    b = page.content(); return "</html>" in b and not re.search(r"(Warning|Notice|Deprecated|Fatal error)</b>|Uncaught", b)


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), headers={"Content-Type": "application/json", **({"X-KYANE-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())["result"]
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def raw(url, data=None, headers=None):
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        r = urllib.request.build_opener(NoRedir).open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, headers=headers or {}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.headers, r.read().decode("utf-8", "replace")


def at_once(png, jobs):
    """同時に送る。"""
    go = threading.Event(); poke = threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: go.wait(0.2), True)], daemon=True); poke.start()
    with cf.ThreadPoolExecutor(12) as ex:
        res = list(ex.map(lambda f: f(), jobs))
    go.set(); poke.join(); return res


def photo(name, size=(2000, 1000)):
    """場所の情報（GPS）入りの JPEG を作る。"""
    im = Image.new("RGB", size, "#9fc4d6"); ex = Image.Exif(); ex[0x010E] = "GPS-SECRET-PLACE"; ex.get_ifd(0x8825).update({1: "N", 2: (35.0, 10.0, 30.0), 3: "E", 4: (136.0, 54.0, 20.0)}); f = TMP / name; im.save(f, exif=ex, quality=85); return f


def again(f, u, **q):
    """開くのに時間切れになったら、もう1度だけ開く（php -S の働き手が、空の接続を握って待つことがある）。"""
    try:
        return f(u, timeout=12000, **q)
    except TimeoutError:
        return f(u, **q)


class Run:
    def __init__(self, p):
        self.br = p.chromium.launch()

    def ctx(self, w=1280, h=900, **k):
        c = self.br.new_context(viewport={"width": w, "height": h}, locale="ja-JP", accept_downloads=True, user_agent=UA, **k); g = c.new_page()
        g.on("pageerror", lambda e: errors.append(f"JS: {e}")); g.on("dialog", lambda d: d.accept()); g0 = g.goto; g.goto = lambda u, **q: again(g0, u, **q); return c, g


def press(loc):
    """押して、次の画面が開くまで待つ（前の画面を読んでしまわないように）。"""
    with loc.page.expect_navigation():
        loc.click()


def login(page, u, name, pw):
    page.goto(u); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def first_user(page, u, setup, name, pw):
    page.goto(u); page.fill("#setup", setup); page.fill("#name", "試験 " + name); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def add_user(page, u, name, pw, role="field"):
    page.goto(u + "?p=user_edit"); page.fill("#name", "担当 " + name); page.fill("#login", name); page.select_option("#role", role); page.fill("#pass", pw); press(page.locator("form button.btn", has_text="保存する"))


def csv(page, url):
    with page.expect_download() as d:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
    return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")


def save(page):
    press(page.locator("button[name=save]").first)


def mark(page, item, m):
    page.locator(f"input[name='ck[{item}]'][value='{m}']").check(force=True)


def tid(page):
    return re.search(r"id=(\d+)", page.url)[1]


def make_site(page, u, name="試験の家"):
    page.goto(u + "?p=client_edit"); page.fill("#f_name", name + "の依頼主"); save(page); c = tid(page); page.goto(u + f"?p=site_edit&client={c}"); page.fill("#f_name", name); page.select_option("#f_every", "y1"); save(page); return tid(page)


def make_face(page, u, site, no, kind="roof"):
    page.goto(u + f"?p=face_edit&site={site}"); page.fill("#f_no", no); page.select_option("#f_kind", kind); page.select_option("#f_dir", "s"); save(page); return tid(page)


def how(page, *k):
    for x in k:
        page.check(f"input[name='how[]'][value={x}]", force=True)


def cookies(ctx, path):
    return "; ".join(f"{c['name']}={c['value']}" for c in ctx.cookies() if c["path"] == path)


def hidden(page, sel):
    return {x.get_attribute("name"): x.get_attribute("value") for x in page.locator(sel + " input[type=hidden]").all()}


def click_map(page, x, y):
    b = page.locator("#map").bounding_box(); page.mouse.click(b["x"] + b["width"] * x, b["y"] + b["height"] * y)


def put(page, *files):
    page.set_input_files("input[name='photo[]']", [str(f) for f in files]); page.wait_for_timeout(700)


PW = "yane-mimawari-1"


# ---------------------------------------------------------------- 普通の置き場 a：入れて、直して、出す
def part_work(r, P):
    U = P + "/a/kyane.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ 最初の登録")
    page.goto(U); check("初めは、最初の人の登録が出る", "最初の人を登録する" in T()); first_user(page, U, "wrong", "ichiko", PW); check("登録の合言葉が違えば登録できない", "最初の登録の合言葉が違います" in T())
    page.fill("#setup", "setup-a"); page.fill("#pass", "short"); press(page.locator("button[name=enter]")); check("短い合言葉を断る", "10 文字以上" in T()); page.fill("#setup", "setup-a"); page.fill("#pass", PW); press(page.locator("button[name=enter]")); check("事務の人で入れる", "ホーム" in T() and "試験 ichiko（事務）" in T())
    c0, p0 = r.ctx(); p0.goto(U); check("登録のあとは、登録の画面が出ない", "最初の人を登録する" in p0.inner_text("body"), False)
    print("■ 依頼主 → 建物 → 面"); page.goto(U + "?p=client_edit"); page.fill("#f_name", '<b>試験</b> 工務店"\''); page.fill("#f_tel", "090-SECRET-TEL"); page.fill("#f_note", "社内だけのメモ"); page.select_option("#f_origin", "visit"); save(page); check("タグが効かない（XSS）", "<b>試験</b> 工務店" in T() and page.locator("h1 b, .card b b").count() == 0); check("こちらから訪ねた依頼主に、訪問販売の決まりが出る", "特定商取引法" in T() and "8日の間は解除" in T()); c = tid(page)
    page.goto(U + f"?p=site_edit&client={c}"); page.fill("#f_name", "試験の家"); page.select_option("#f_every", "y1"); page.select_option("#f_teiki12", "yes"); page.fill("#f_start_on", "2026-02-30"); save(page); check("無い日付を断る", "暦に無いか読めない日付" in T()); check("入れた値は残る", page.input_value("#f_start_on"), "2026-02-30"); page.fill("#f_start_on", "令和8年1月10日"); page.fill("#f_note", "現場への連絡です"); save(page); s = tid(page); check("建物を足せる・定期報告の代わりにならないと出る", "試験の家" in T() and "代わりになりません" in T())
    t1 = make_face(page, U, s, "R1"); check("面を足せる・和暦の期限", "2026-01-10" in T() and "日過ぎた" in T()); page.goto(U + f"?p=face_edit&site={s}"); page.fill("#f_no", "R1"); page.select_option("#f_kind", "wall"); save(page); check("同じ番号を断る", "同じ番号の面" in T()); page.fill("#f_no", "W1"); page.fill("#f_area", "12.34"); save(page); check("読めない数を断る", "小数は1けた" in T()); page.fill("#f_area", "１２０"); page.check("input[value=road]"); press(page.locator("button[name=more]")); check("続けて次の面を足せる", page.input_value("#f_no"), ""); page.fill("#f_no", "B1"); page.select_option("#f_kind", "bal"); save(page); t3 = tid(page)
    print("■ 図と面の写真"); plan = TMP / "plan.png"; Image.new("RGB", (900, 600), "#eef3e6").save(plan); page.goto(U + f"?p=map&id={s}"); put(page, plan); press(page.locator("button", has_text="ファイルを足す")); check("写り込みを確かめた印が無いと、写真を置けない", "印を付けてください" in T() and page.locator("#map img").count() == 0); put(page, plan); page.check("input[name=clear]"); press(page.locator("button", has_text="ファイルを足す")); check("図の画像を置ける", page.locator("#map img").count(), 1)
    page.select_option("#mface", t1); click_map(page, .25, .5); press(page.locator("button", has_text="位置を保存")); check("押した所に印が付く", re.search(r"left:2[45]", page.locator("#map .pin").first.get_attribute("style")) is not None); check("次の位置なしの面が選ばれる", page.input_value("#mface") not in ("0", t1)); page.goto(U + f"?p=site&id={s}"); press(page.locator("#map a.pin").first); check("印から面を開ける", "R1 屋根（南）" in T()); put(page, photo("roof.jpg")); page.check("input[name=clear]"); press(page.locator("button", has_text="ファイルを足す")); check("面の写真の上に場所を置く図が出る", page.locator("#map img").count(), 1)
    print("■ 飛行の記録"); page.goto(U + f"?p=flight_edit&site={s}"); page.fill("#f_flown_on", D(-1)); page.select_option("#f_state", "done"); page.select_option("#f_permit", "none"); page.check("input[name='specials[]'][value=near30]"); save(page); check("30m以内を「特定飛行に当たらない」にできない", "特定飛行に当たる飛ばし方" in T()); check("選んだ印は残る", page.is_checked("input[name='specials[]'][value=near30]")); page.select_option("#f_permit", "has"); page.fill("#f_t_from", "9:10"); page.fill("#f_t_to", "0928"); save(page); t = T(); check("足りない記録を知らせる", [w for w in ("記録に抜けているもの", "許可・承認の番号", "飛行計画の通報", "飛行日誌への記載") if w not in t], []); check("時刻をそろえる", (page.input_value("#f_t_from"), page.input_value("#f_t_to")), ("09:10", "09:28")); check("飛行日誌の代わりでないと出る", "飛行日誌の代わりにはなりません" in t); fl = tid(page)
    page.select_option("#f_event", "yes"); page.fill("#f_event_note", "着陸で脚が曲がった"); save(page); check("事故・異常のとき、報告の決まりが出る", "国土交通大臣に報告" in T()); page.select_option("#f_event", "no"); page.fill("#f_event_note", ""); save(page)
    print("■ 点検の記録"); page.goto(U + f"?p=insp_edit&face={t1}"); check("初めは、どの項目も未確認", page.locator(".seg input:checked").evaluate_all("a => a.every(x => x.value === '')")); check("屋根の面に、外壁の項目は出ない", page.locator("input[name='ck[hibi_k]']").count(), 0); page.fill("#f_done_on", D(1)); mark(page, "koke", "none"); how(page, "drone"); page.select_option("#f_judge", "keep"); save(page); check("先の日付を断る", "今日より後" in T()); check("選んだ印は残る", page.locator("input[name='ck[koke]'][value=none]").is_checked() and page.is_checked("input[name='how[]'][value=drone]"))
    page.fill("#f_done_on", D(-1)); mark(page, "zure", "d"); check("所見を押すと、ようすの欄が出る", page.locator("textarea[name='nt[zure]']").is_visible()); save(page); check("落ちそうな所で「様子を見る」は、理由が要る", "早く知らせる" in T() and "理由" in T()); mark(page, "zure", "l"); page.select_option("#f_judge", "expert"); page.fill("textarea[name='nt[zure]']", "右の軒先（試験）"); page.fill("#f_findings", "雨漏りの心配はありません"); save(page); check("約束になる言葉を断る", "約束と受け取られる言葉" in T()); page.fill("#f_findings", "火災保険で直せます"); page.check("input[name=open_ok]"); save(page); check("保険の言葉は、印があっても断る", "保存しません" in T())
    page.fill("#f_findings", "ずれが広く見えます"); page.uncheck("input[name=open_ok]"); page.fill("#f_shots", "30"); page.fill("#f_memo", "社内だけのメモ"); page.select_option("#flight_id", fl); put(page, photo("a.jpg"), photo("b.jpg", (800, 600))); page.fill("input[name=cap]", "南の面"); save(page); check("印が無いと、写真つきで保存できない", "印を付けてください" in T()); put(page, photo("a.jpg"), photo("b.jpg", (800, 600))); page.check("input[name=clear]"); save(page); t = T(); check("保存できる・確かめの行ができる・傷みの場所の画面へ", "点検を保存しました" in t and "「建築士・専門の会社に見てもらう」を足しました" in t and "新しい場所を足す" in t); i1 = tid(page)
    page.goto(U + f"?p=insp_edit&id={i1}"); check("写真が付いた", page.locator(".photos img").count(), 2); src = urllib.parse.urljoin(page.url, page.locator(".photos img").first.get_attribute("src")); b = page.request.get(src).body(); im = Image.open(io.BytesIO(b)); check("写真の場所の情報（GPS）が落ちている", b"GPS-SECRET" not in b and not im.getexif()); check("小さくしてある", max(im.size) <= 1600); check("写真は、入らないと見られない", "ログイン" in raw(src)[2]); check("写真の置き場は、外から読めない作り（.htaccess）", "Require all denied" in (ROOT / "outputs/local/a/kyane_data/.htaccess").read_text())
    fake = TMP / "fake.png"; fake.write_text("<?php echo 1;"); page.goto(U + f"?p=face&id={t1}"); put(page, fake); page.check("input[name=clear]"); press(page.locator("button", has_text="ファイルを足す")); check("中身が画像でないファイルを断る", "選んで" in T())
    print("■ 傷みの場所と見比べ"); page.goto(U + f"?p=marks&id={i1}"); page.select_option("#f_kind", "shift"); page.select_option("#f_level", "s"); page.select_option("#f_change", "first"); save(page); check("写真の上を押していないと断る", "押してください" in T()); click_map(page, .4, .6); check("押すと知らせが出る", "場所を押しました" in T()); page.fill("#f_part", "右の軒先"); page.fill("#f_size", "20cm"); put(page, photo("c.jpg", (900, 700))); page.check("input[name=clear]"); save(page); check("場所を足せる", "場所1 ずれ・浮き を保存しました" in T() and page.locator("#map a.pin").count() == 1)
    page.goto(U + f"?p=insp_edit&face={t1}"); page.fill("#f_done_on", D(0)); mark(page, "zure", "l"); how(page, "ground"); page.select_option("#f_judge", "expert"); save(page); check("同じ確かめを増やさない", "新しく作っていません" in T()); check("まだ見比べていない場所が出る", "この回でまだ見比べていない場所" in T()); press(page.locator("a", has_text="見比べて入れる")); check("前に見たときの写真と大きさが出る", "20cm" in T() and page.locator("#add .photos img").count() == 1); page.select_option("#f_level", "m"); page.select_option("#f_change", "first"); save(page); check("前があるのに「初めて」は断る", "の記録があります" in T()); page.select_option("#f_change", "wider"); page.fill("#f_size", "45cm"); put(page, photo("d.jpg", (900, 700))); page.check("input[name=clear]"); save(page); i2 = tid(page); page.goto(U + f"?p=face&id={t1}"); press(page.locator("a", has_text="写真を見比べる").first); t = T(); check("回ごとの写真が並ぶ", ("20cm" in t and "45cm" in t and "前より広がった" in t, page.locator(".cmp img").count()), (True, 2))
    print("■ 写り込みを隠す"); press(page.locator("a", has_text="隠す").first); m = page.url; mid = tid(page); before = page.request.get(U + f"?p=file&id={mid}").body(); check("囲む前は押せない", page.is_disabled("#go")); b = page.locator("#mk").bounding_box(); page.mouse.move(b["x"] + b["width"] * .2, b["y"] + b["height"] * .2); page.mouse.down(); page.mouse.move(b["x"] + b["width"] * .5, b["y"] + b["height"] * .5, steps=4); page.mouse.up(); check("囲んだ数が出る", "1 か所" in T()); press(page.locator("#go")); check("隠せる・元の写真は残さない", "隠しました" in T() and "隠した所あり" in T()); check("写真が変わった", page.request.get(U + f"?p=file&id={mid}").body() != before)
    page.goto(U + f"?p=insp_edit&face={t3}"); f = {**hidden(page, "form[data-once]"), "done_on": D(-2), "kind": "teiki", "judge": "keep", "ck[haisui]": "none", "how[]": "hand"}; ck = cookies(ctx, "/a/"); res = at_once(P + "/a/kyane-mascot.png", [lambda: raw(U + f"?p=insp_edit&face={t3}", f, {"Cookie": ck})[0]] * 6); page.goto(U + f"?p=face&id={t3}"); check("同じ画面から6回同時に送っても、記録は1つ", (set(res), page.locator("a[href*='p=insp_edit&id=']").count()), ({302}, 1)); check("一部しか見ていないと分かる", "見た 1 項目に傷みなし（未確認" in T())
    print("■ 順に点検する"); page.goto(U + f"?p=walk&site={s}"); check("残りの数（きょう点検した面は外れる）", "残り 2 面" in T()); press(page.locator("a.btn", has_text="次の面を点検する")); f1 = page.inner_text("h1"); how(page, "drone"); mark(page, "haisui" if "B1" in f1 else "uki", "s" if "W1" in f1 else "none"); page.select_option("#f_judge", "keep"); press(page.locator("button[name=next]")) if "B1" in f1 else save(page)
    if "W1" in f1:
        check("浮きを写真だけで「様子を見る」にできない", "写真では決められません" in T()); page.select_option("#f_judge", "near"); press(page.locator("button[name=next]"))
    check("保存すると、次の面が開く", page.inner_text("h1") != f1 and "点検を入れる" in page.inner_text("h1")); how(page, "drone"); w1 = "W1" in page.inner_text("h1"); mark(page, "uki" if w1 else "haisui", "s" if w1 else "none"); page.select_option("#f_judge", "near" if w1 else "keep"); press(page.locator("button[name=next]")); check("全部終わると、終わりと出る", "全部入りました" in T())
    print("■ 直しと確かめ"); page.goto(U + "?p=works"); check("自動で作った行は、確かめだけ（工事は作らない）", "建築士・専門の会社に見てもらう" in T() and "直し（工事）" not in T()); press(page.locator("tr", has_text="建築士・専門の会社").locator("a", has_text="開く")); w = page.url; page.select_option("#f_state", "asked"); save(page); check("返事待ちに日が要る", "依頼主に伝えた日" in T()); page.fill("#f_told_on", D(0)); page.set_input_files("input[name='photo[]']", str(PRINT / "dummy.pdf")); page.check("input[name=clear]"); save(page); check("保存できる", "返事待ち" in T()); page.goto(w); check("専門の会社の報告書の PDF を置ける", page.locator(".photos a.pdf").count(), 1)
    page.goto(U + f"?p=work_edit&face={t1}"); page.select_option("#f_kind", "naosu"); check("工事を選ぶと、契約と許可のことが出る", "500万円" in page.inner_text("#lic")); page.fill("#f_what", "ずれた屋根材を直す"); page.select_option("#f_state", "ok"); page.fill("#f_told_on", D(0)); page.fill("#f_reply", "お願いする"); page.select_option("#f_contract", "own"); save(page); check("自分で請けるなら、別の契約の確かめが要る", "別の契約書" in T()); page.fill("#f_lic", "別の契約書・きょう説明"); save(page); check("確かめを書けば保存できる", "点検した会社が自分で請ける" in T())
    print("■ 報告書・写真一式・CSV"); page.goto(U + f"?p=report&site={s}"); page.fill("#cm", "雨漏りの心配はありません"); press(page.locator("form button", has_text="保存する").first); check("まとめの約束の言葉を断る", "約束と受け取られる" in T()); page.fill("#cm", "3つの面を点検しました（試験のまとめ）"); press(page.locator("form button", has_text="保存する").first); z = page.locator("a", has_text="写真一式").get_attribute("href"); press(page.locator("a", has_text="報告書を印刷する")); t = T(); check("報告書", [x for x in ("試験のまとめ", "右の軒先", "試験 ichiko", "見本の登録 第1号", "証明ではなく", "未確認", "工事をすすめるものではなく", "20cm", "45cm") if x not in t], []); check("報告書に、連絡先・社内のメモ・現場への連絡が出ない", [x for x in ("SECRET", "社内だけ", "現場への連絡") if x in t], [])
    page.goto(U)
    with page.expect_download() as dl:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", urllib.parse.urljoin(U, z))
    zf = zipfile.ZipFile(dl.value.path()); nm = zf.namelist(); check("写真一式の ZIP（中身が壊れていない・一覧が付く・GPS が無い）", (zf.testzip(), "写真の一覧.csv" in nm, len([x for x in nm if x.endswith(".jpg")]) >= 4, any(b"GPS-SECRET" in zf.read(x) for x in nm)), (None, True, True, False))
    for k in ("faces", "insps", "marks", "works", "flights", "due", "clients"):
        x = csv(page, U + f"?p=csv&t={k}"); check(f"CSV {k}", len(x.splitlines()) >= 2 and "社内だけ" not in x and "現場への連絡" not in x)
    f = TMP / "in.csv"; f.write_text("依頼主,建物,面の番号,種類,広さm2\n新しい工務店,新しい家,R1,屋根,150\n新しい工務店,新しい家,R2,屋根,abc\n", encoding="utf-8"); page.goto(U + "?p=import"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("読めない行があれば入れない・行の番号を言う", "3 行目：広さm2「abc」" in T()); f.write_text(f.read_text().replace("abc", "160"), encoding="utf-8"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("CSV で面が入る", "面を 2 足し" in T())
    print("■ AI の窓口"); check("合言葉が違うと断る", mcp(U, "bad", "summary")[0], 401); q = mcp(U, "testtoken-a", "summary"); check("概要", (q[0], q[1]["faces"]), (200, 5)); st, q = mcp(U, "testtoken-a", "draft_inspection", {"face_id": int(t1), "done_on": D(0), "person": "AI", "kind": "teiki", "judge": "keep", "how": ["ground"], "checks": {"koke": "none"}, "findings": "下書きの文"}); check("下書きを作れる", st, 200); page.goto(U); check("ホームに下書きが出る", "AI の下書き" in T()); page.goto(U + f"?p=insp_edit&id={q['draft_id']}"); save(page); check("人が確かめて記録になる", "点検を保存しました" in T()); page.goto(U); check("下書きの一覧から消える", "AI の下書き" not in T())
    e = {**os.environ, "KYANE_URL": U, "KYANE_TOKEN": "testtoken-a"}; o = subprocess.run(["php", str(ROOT / "public/kyane_mcp.php")], input="\n".join(json.dumps(x) for x in ({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {}}, {"jsonrpc": "2.0", "id": 2, "method": "tools/list"}, {"jsonrpc": "2.0", "id": 3, "method": "tools/call", "params": {"name": "ky_buildings", "arguments": {}}})) + "\n", capture_output=True, text=True, env=e, timeout=60).stdout.splitlines(); check("手元のブリッジ", (len(o), len(json.loads(o[1])["result"]["tools"]), "試験の家" in o[2]), (3, 11, True))


# ---------------------------------------------------------------- 普通の置き場 b・c：2社分を置いても混ざらない・停止・役割・回数の上限
def part_role(r, P):
    B, C = P + "/b/kyane.php", P + "/c/kyane.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ 2社分を同じホストに置く"); first_user(page, B, "setup-b", "boss", PW); s = make_site(page, B, "Bの家"); t = make_face(page, B, s, "R1"); t2 = make_face(page, B, s, "R2")
    c2, p2 = r.ctx(); first_user(p2, C, "setup-c", "boss", PW); make_site(p2, C, "Cの家"); cb = [c for c in ctx.cookies() if c["path"] == "/b/"]; cc = [c for c in c2.cookies() if c["path"] == "/c/"]
    page.goto(C); check("b に入った画面で c を開いても、入っていない", "ログイン" in page.inner_text("h1")); check("Cookie の名前と届く範囲が別", (cb[0]["name"] != cc[0]["name"], cb[0]["path"], cc[0]["path"]), (True, "/b/", "/c/"))
    x = raw(C + "?p=clients", headers={"Cookie": f"{cc[0]['name']}={cb[0]['value']}"})[2]; check("b の印を c の名前で送っても入れない（名前も合言葉も同じ人）", "Bの家" not in x and "Cの家" not in x and "ログイン" in x); check("AI の合言葉も別", (mcp(C, "testtoken-b", "summary")[0], mcp(C, "testtoken-c", "summary")[1]["buildings"]), (401, 1)); check("データが混ざらない", "Bの家" not in (p2.goto(C + "?p=sites") and p2.inner_text("body")))
    print("■ 現場担当"); add_user(page, B, "genba", PW + "g"); check("人を足せる", "担当 genba" in T()); c3, g = r.ctx(390, 844, is_mobile=True, has_touch=True); G = lambda: g.inner_text("body"); login(g, B, "genba", PW + "g"); check("現場担当で入れる", "きょうの点検" in G() and "依頼主" not in g.inner_text("nav"))
    page.goto(B + f"?p=insp_edit&face={t2}"); mark(page, "koke", "none"); how(page, "ground"); page.select_option("#f_judge", "keep"); save(page); oi = tid(page)
    ng = ("clients", "client&id=1", "client_edit", "site_edit&id=1", "map&id=1", "face_edit&id=1", "work_edit&face=1", "due", "report&site=1", "zip&site=1&from=2026-01-01&to=2026-12-31", "users", "user_edit", "import", "csv&t=faces", "settings", "file_edit&id=1", "file_add&o=site&id=1", f"print&f=face&id={t}", f"print&f=report&site={s}&from=2026-01-01&to=2026-12-31", f"insp_edit&id={oi}"); check("事務だけの画面と、ほかの人の記録を、サーバーで断る", {q: g.goto(B + "?p=" + q).status for q in ng}, {q: 403 for q in ng})
    check("点検の用紙は開ける", g.goto(B + f"?p=print&f=walk&site={s}").status, 200); g.goto(B + f"?p=insp_edit&face={t}"); mark(g, "hibi_y", "s"); how(g, "pole"); g.select_option("#f_judge", "near"); save(g); check("点検を入れられる", "点検を保存しました" in G()); mi = tid(g); g.goto(B + f"?p=insp_edit&id={mi}"); check("自分の記録を開ける・消すボタンは無い", g.locator("button[name=del]").count(), 0); f = {**hidden(g, "form[data-once]"), "del": "1"}; check("送っても消せない", raw(B + f"?p=insp_edit&id={mi}", f, {"Cookie": cookies(c3, "/b/")})[0], 403)
    g.goto(B + f"?p=marks&id={oi}"); check("ほかの人の回に、場所を足す欄は出ない", g.locator("#add").count(), 0); check("送っても足せない", raw(B + f"?p=marks&id={oi}", {"csrf": f["csrf"], "mark": "0", "x": "1", "y": "1", "kind": "crack", "level": "s", "change": "first"}, {"Cookie": cookies(c3, "/b/")})[0], 403)
    page.goto(B + "?p=works"); check("記録に名前が残る", "担当 genba" in (page.goto(B + f"?p=face&id={t}") and T())); page.goto(B + "?p=works"); press(page.locator("a", has_text="開く").first); wid = tid(page); check("決まる前の確かめは済みにできない", g.goto(B + f"?p=work_done&id={wid}").status, 409); page.fill("#f_told_on", D(0)); page.select_option("#f_state", "ok"); save(page); g.goto(B + "?p=works"); press(g.locator("a", has_text="済みにする").first); g.fill("#result", "近くで見て、割れを2か所数えた"); press(g.locator("button", has_text="済みにする")); check("決まった確かめを済みにできる", "済みにしました" in G() and "割れを2か所数えた" in G())
    page.goto(B + f"?p=work_edit&face={t}"); page.select_option("#f_kind", "naosu"); page.fill("#f_what", "屋根材を直す"); page.fill("#f_told_on", D(0)); page.fill("#f_reply", "頼む"); page.select_option("#f_contract", "client"); page.select_option("#f_state", "ok"); save(page); wid = ctx.request.get(B + f"?p=face&id={t}").text(); wid = max(int(x) for x in re.findall(r"p=work_edit&amp;id=(\d+)", wid)); check("現場担当は、工事を済みにできない", g.goto(B + f"?p=work_done&id={wid}").status, 409)
    print("■ 停止・合言葉の変更"); g.goto(B + f"?p=insp_edit&face={t2}"); mark(g, "koke", "none"); how(g, "ground"); g.select_option("#f_judge", "keep"); page.goto(B + "?p=users"); press(page.locator("tr", has_text="genba").locator("a")); page.uncheck("input[name=active]"); press(page.locator("form button.btn", has_text="保存する")); n0 = page.goto(B + f"?p=face&id={t2}") and page.locator("a[href*='p=insp_edit&id=']").count()
    save(g); check("停止した人の、開いたままの画面から保存できない", "入り直しが必要です" in G()); page.goto(B + f"?p=face&id={t2}"); check("記録は増えていない", page.locator("a[href*='p=insp_edit&id=']").count(), n0); g.goto(B); check("停止した人の画面は、ログインに戻る", "ログイン" in g.inner_text("h1")); login(g, B, "genba", PW + "g"); check("停止した人は入れない", "いまは使えない人" in G())
    page.goto(B + "?p=user_edit&id=1"); page.uncheck("input[name=active]"); press(page.locator("form button.btn", has_text="保存する")); check("最後の事務の人は停止できない", "入れる事務の人が、ほかにいません" in T()); c4, h = r.ctx(); login(h, B, "boss", PW); check("別の端末でも入れる", "ホーム" in h.inner_text("body")); page.goto(B + "?p=password"); page.fill("#old", PW); page.fill("#new", PW + "-new"); page.fill("#new2", PW + "-new"); press(page.locator("form button", has_text="変える")); check("合言葉を変えた本人は、そのまま使える", "合言葉を変えました" in T()); h.goto(B); check("ほかの端末は入り直し", "ログイン" in h.inner_text("h1")); login(h, B, "boss", PW); check("古い合言葉では入れない", "合言葉が違う" in h.inner_text("body"))
    print("■ 偽の送信・回数の上限"); check("印の無い送信を断る", raw(B + "?p=client_edit", {"name": "x"}, {"Cookie": cookies(ctx, "/b/")})[0], 400); check("外から設定とデータが読めない作り（.htaccess）", "Require all denied" in (ROOT / "public/.htaccess").read_text() and (ROOT / "outputs/local/b/kyane_data/.htaccess").is_file())
    res = at_once(P + "/c/kyane-mascot.png", [lambda: raw(C + "?p=login", {"login": "boss", "pass": "bad", "enter": "1"})[0]] * 24); check("ログインの間違いは、同時に送っても10回まで", (res.count(200), res.count(429)), (10, 14)); check("止まっているあいだは、正しい合言葉でも入れない", raw(C + "?p=login", {"login": "boss", "pass": PW, "enter": "1"})[0], 429); check("もう入っている人は、そのまま使える", "Cの家" in (p2.goto(C + "?p=sites") and p2.inner_text("body"))); res = [mcp(C, "bad", "summary")[0] for _ in range(11)]; check("AI の窓口も10回まで（前の1回と合わせて）", (res.count(401), res[-1]), (9, 429))


# ---------------------------------------------------------------- デモ
def part_demo_pc(r, P):
    U = P + "/kyane.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（PC の画面）")
    for name, q in {"home": "", "clients": "?p=clients", "client": "?p=client&id=3", "sites": "?p=sites", "site": "?p=site&id=1", "map": "?p=map&id=1", "walk": "?p=walk&site=1", "face": "?p=face&id=1", "face_edit": "?p=face_edit&id=1", "insp": "?p=insp_edit&face=3", "insps": "?p=insps", "marks": "?p=marks&id=5", "mark": "?p=mark&id=2", "mask": "?p=mask&id=2", "works": "?p=works&all=1", "work": "?p=work_edit&id=2", "due": "?p=due", "flights": "?p=flights", "flight": "?p=flight_edit&id=3", "report": "?p=report&site=1", "users": "?p=users", "import": "?p=import", "settings": "?p=settings", "rules": "?p=rules"}.items():
        s = page.goto(U + q); check(f"開く {name}", s.status == 200 and whole(page)); page.screenshot(path=str(SHOTS / f"{name}.png"), full_page=True)
    check("デモは noindex を付けない", page.locator("meta[name=robots]").count(), 0); page.goto(U); t = T() + (page.goto(U + "?p=due") and T()) + (page.goto(U + "?p=works") and T()); check("見本に、過ぎた・近い・未確認・返事待ち・下書き・飛行の抜けの例がある", [w for w in ("日過ぎた", "あと", "未確認", "返事待ち", "AI の下書き", "そろっていない") if w not in t], []); check("デモでは AI の窓口は閉じている", mcp(U, "x", "summary")[0], 404); check("デモでは人を足せない", page.goto(U + "?p=user_edit").status, 404)
    page.goto(U + "?p=report&site=1"); press(page.locator("button[name=adopt]")); check("AI の下書きを、確かめて報告書に入れられる", "下書きを確かめて" in T() and "南の屋根は" in page.input_value("#cm"))


def part_demo_paper(r, P):
    U = P + "/kyane.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（説明のページ・印刷・スマホ）"); page.goto(P + "/"); ld = json.loads(page.locator('script[type="application/ld+json"]').inner_text()); check("JSON-LD", sorted(x["@type"] for x in ld["@graph"]), ["BreadcrumbList", "FAQPage", "SoftwareApplication", "WebPage"])
    check("説明のページ", "屋根外壁点検台帳" in page.title() and "無料" not in T() and not re.search(r"\d円", T())); page.screenshot(path=str(SHOTS / "lp.png"), full_page=True); page.goto(U + "?p=report&site=1"); q = page.locator("a[href*='f=report']").get_attribute("href").split("?p=print&")[1]
    for name, q in {"houkoku": q, "daichou": "f=face&id=1", "youshi": "f=walk&site=1"}.items():
        s = page.goto(U + "?p=print&" + q); t = T(); check(f"印刷 {name}（断りが付き、連絡先が出ない）", s.status == 200 and whole(page) and "証明ではなく" in t and "000-1111" not in t); page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True); page.pdf(path=str(PRINT / f"{name}.pdf"), prefer_css_page_size=True)
    c2, p2 = r.ctx(); p2.goto(U + "?p=client_edit"); p2.fill("#f_name", "ほかの訪問者"); save(p2); page.goto(U + "?p=clients"); check("訪問者ごとに別のデータ", "ほかの訪問者" in T(), False)
    c3, m = r.ctx(390, 844, is_mobile=True, has_touch=True, device_scale_factor=2)
    for name, q in {"home": "", "site": "?p=site&id=1", "face": "?p=face&id=1", "insp": "?p=insp_edit&face=1", "marks": "?p=marks&id=5", "mark": "?p=mark&id=2", "mask": "?p=mask&id=2", "walk": "?p=walk&site=1", "works": "?p=works", "flights": "?p=flights", "flight": "?p=flight_edit&id=2", "report": "?p=report&site=1", "map": "?p=map&id=1", "rules": "?p=rules"}.items():
        m.goto(U + q); check(f"スマホ幅 {name}", no_overflow(m)); m.screenshot(path=str(SHOTS / f"mobile_{name}.png"), full_page=True)
    m.goto(U); press(m.locator("button[value=field]")); check("現場担当の画面に切り替えられる", "きょうの点検" in m.inner_text("h1") and m.goto(U + "?p=clients").status == 403); m.goto(U); m.screenshot(path=str(SHOTS / "mobile_field.png"), full_page=True); check("点検の選ぶボタンは、指で押せる大きさ", m.goto(U + "?p=insp_edit&face=1") and min(m.locator(".seg label").evaluate_all("a => a.map(x => x.getBoundingClientRect().height)")) >= 44); m.goto(P + "/"); check("スマホ幅 説明のページ", no_overflow(m))


(PRINT / "dummy.pdf").write_bytes(b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")
PARTS = {"work": (part_work, "plain"), "role": (part_role, "plain"), "demo_pc": (part_demo_pc, "demo"), "demo_paper": (part_demo_paper, "demo")}
if A.part:
    f, k = PARTS[A.part]; png = getattr(A, k).rstrip("/") + ("/a" if k == "plain" else "") + "/kyane-mascot.png"
    # php -S は、接続の取り合いに負けた働き手が次の接続まで待つことがある（製品ではなく試験用サーバーの癖）。画像を取り続けて起こす
    threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: time.sleep(0.4), 1)], daemon=True).start()
    with sync_playwright() as p:
        run = Run(p)
        try:
            f(run, getattr(A, k).rstrip("/"))
        except Exception as e:  # noqa: BLE001 途中で止まったら NG に数える
            errors.append(f"途中で止まった：{type(e).__name__} {str(e)[:600]}")
        run.br.close()
    print(f"@@{n[0]} {json.dumps(errors, ensure_ascii=False)}", flush=True); os._exit(1 if errors else 0)
t0 = time.time(); go = [k for k, v in PARTS.items() if getattr(A, v[1])]; url = [x for k in ("plain", "demo") if getattr(A, k) for x in (f"--{k}", getattr(A, k))]
ps = {k: subprocess.Popen([sys.executable, __file__, "--part", k, *url], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True) for k in go}; total, bad = 0, []
for k, x in ps.items():
    o = x.communicate()[0]; m = re.search(r"^@@(\d+) (.*)$", o, re.M); print(f"===== {k}\n" + re.sub(r"^@@.*\n?", "", o, flags=re.M))
    if m:
        total += int(m[1]); bad += [f"{k}: {e}" for e in json.loads(m[2])]
    else:
        bad.append(f"{k}: 結果が出なかった")
print(f"{'NG ' + str(len(bad)) if bad else 'OK'}（{total} 件・{time.time() - t0:.0f}秒）")
for e in bad:
    print("  NG:", e)
sys.exit(1 if bad else 0)
