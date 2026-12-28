# Put this login check inside your app. pip install requests
import uuid, requests
URL = "https://YOUR-DOMAIN/api.php"
APP_SECRET = "paste from Products page"
r = requests.post(URL, timeout=10, data={"action": "login", "app_secret": APP_SECRET,
    "username": input("Username: "), "password": input("Password: "),
    "device": str(uuid.getnode())}).json()
if not r["ok"]:
    raise SystemExit("Login failed: " + r["error"])
print("Welcome to", r["product"], "until", r["expires"])
