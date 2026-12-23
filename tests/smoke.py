"""Use a fresh local demo. Creates one fictional ticket."""
import http.cookiejar
import json
import os
import pathlib
import re
import time
import urllib.request

base = 'http://127.0.0.1:8000'
session = urllib.request.build_opener(
    urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
)
secret = dict(line.split('=', 1) for line in pathlib.Path('.demo.env').read_text().splitlines() if '=' in line)
def token():
    html = session.open(base, timeout=10).read().decode()
    return re.search(r'name="csrf-token" content="([^"]+)"', html)[1]

def call(path, payload=None):
    request = urllib.request.Request(
        base + path, None if payload is None else json.dumps(payload).encode(),
        {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf}
    )
    with session.open(request, timeout=15) as response:
        return json.loads(response.read() or b'null')

csrf = token()
call('/session', {'email':'agent@example.test','password':secret['DEMO_PASSWORD']})
csrf = token()
ticket = call('/tickets', {'customer':'QA','subject':'Annual renewal refund','question':'Can I get a refund?'})['id']
call(f'/tickets/{ticket}/draft', {'revision':0})
for _ in range(25):
    item = next(t for t in call('/inbox')['tickets'] if t['id'] == ticket)
    if item['status'] != 'drafting':
        break
    time.sleep(1)
assert item['status'] == 'review' and '14 days' in item['draft']
call(f'/tickets/{ticket}/approve', {'revision':1,'reply':item['draft']})
print('Authentication, retrieval, queue and approval passed')
