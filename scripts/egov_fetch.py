#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと kyane が使う法令を全部）"""
import concurrent.futures as cf
import pathlib
import sys
import urllib.request

OUT = pathlib.Path(__file__).resolve().parent.parent / "outputs" / "egov"
LAWS = {
    "327AC0000000231": "航空法",
    "327M50000800056": "航空法施行規則",
    "428AC1000000009": "重要施設の周辺地域の上空における小型無人機等の飛行の禁止に関する法律",
    "325AC0000000201": "建築基準法",
    "325CO0000000338": "建築基準法施行令",
    "325M50004000040": "建築基準法施行規則",
    "129AC0000000089": "民法",
    "351AC0000000057": "特定商取引に関する法律",
    "324AC0000000100": "建設業法",
    "331CO0000000273": "建設業法施行令",
    "337AC0000000069": "建物の区分所有等に関する法律",
    "415AC0000000057": "個人情報の保護に関する法律",
    "347M50002000032": "労働安全衛生規則",
    "325AC0000000131": "電波法",
}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers={"User-Agent": "law-verify/0.1"})
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


def fetch_all(ids):
    with cf.ThreadPoolExecutor(3) as ex:
        list(ex.map(fetch, ids))


if __name__ == "__main__":
    fetch_all(sys.argv[1:] or LAWS); print("ok")
