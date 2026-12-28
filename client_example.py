# Login check for your app. pip install requests
import uuid, time, requests
URL = "https://YOUR-DOMAIN/api.php"
APP_SECRET = "paste from Days & prices page"
data = {"app_secret": APP_SECRET, "username": input("Username: "),
        "password": input("Password: "), "device": str(uuid.getnode())}
def call(action):
    return requests.post(URL, timeout=10, data={**data, "action": action}).json()
r = call("login")
if not r["ok"]:
    raise SystemExit("Login failed: " + r["error"])
print("Welcome to", r["product"])
while True:  # a device reset, ban or expiry closes the app
    time.sleep(60)
    r = call("check")
    if not r["ok"]:
        raise SystemExit("Session ended: " + r["error"])
