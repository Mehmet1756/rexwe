
import os
import sys
import time
import signal
import shutil
import subprocess
import urllib.request
import urllib.error

BASE_DIR = os.path.dirname(os.path.abspath(__file__))

PHP_HOST = "127.0.0.1"
PHP_PORT = 8080

PHP_URL = f"http://{PHP_HOST}:{PHP_PORT}/login.php"

processes = []


def start_process(name, command):
    print(f"[REXWE] {name} başlatılıyor...")

    process = subprocess.Popen(
        command,
        cwd=BASE_DIR
    )

    processes.append((name, process))
    return process


def stop_all():
    print("\n[REXWE] Servisler durduruluyor...")

    for name, process in reversed(processes):
        if process.poll() is None:
            print(f"[REXWE] {name} kapatılıyor...")
            process.terminate()

    for name, process in reversed(processes):
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()

    print("[REXWE] Bütün başlatılan servisler kapatıldı.")


def wait_for_site(process, timeout=15):
    print("[REXWE] PHP sunucusu kontrol ediliyor...")

    start = time.time()

    while time.time() - start < timeout:

        if process.poll() is not None:
            raise RuntimeError(
                f"PHP sunucusu kapandı. Kod: {process.returncode}"
            )

        try:
            request = urllib.request.Request(
                PHP_URL,
                method="GET"
            )

            with urllib.request.urlopen(
                request,
                timeout=3
            ) as response:

                headers = response.headers

                router_header = headers.get(
                    "X-Rexwe-Router",
                    ""
                )

                if router_header.lower() == "active":
                    print("[REXWE] Router doğrulandı.")
                    return True

        except urllib.error.HTTPError as error:
            router_header = error.headers.get(
                "X-Rexwe-Router",
                ""
            )

            if router_header.lower() == "active":
                print("[REXWE] Router doğrulandı.")
                return True

        except Exception:
            pass

        time.sleep(0.5)

    raise RuntimeError(
        "PHP sunucusu zamanında yanıt vermedi veya router doğrulanamadı."
    )


def main():

    if not shutil.which("php"):
        raise RuntimeError("PHP bulunamadı.")

    bot_file = os.path.join(
        BASE_DIR,
        "telegram_bot.php"
    )

    router_file = os.path.join(
        BASE_DIR,
        "router.php"
    )

    index_file = os.path.join(
        BASE_DIR,
        "index.php"
    )

    if not os.path.isfile(bot_file):
        raise RuntimeError("telegram_bot.php bulunamadı.")

    if not os.path.isfile(router_file):
        raise RuntimeError("router.php bulunamadı.")

    if not os.path.isfile(index_file):
        raise RuntimeError("index.php bulunamadı.")

    print("\n================================")
    print("       REXWE SYSTEM")
    print("================================")

    site_process = start_process(
        "REXWE SECURE WEB SERVER",
        [
            "php",
            "-d", "opcache.enable=0",
            "-d", "opcache.enable_cli=0",
            "-d", f"sys_temp_dir={os.path.join(BASE_DIR, 'tmp')}",
            "-S",
            f"{PHP_HOST}:{PHP_PORT}",
            router_file
        ]
    )

    wait_for_site(site_process)

    start_process(
        "REXWE TELEGRAM BOT",
        [
            "php",
            "-d", "opcache.enable_cli=0",
            bot_file
        ]
    )

    print("\n================================")
    print("       REXWE SYSTEM ACTIVE")
    print("================================")
    print(f"Site: http://{PHP_HOST}:{PHP_PORT}")
    print("Router: ACTIVE")
    print("Gateway: Router üzerinden koruma")
    print("Telegram Bot: ACTIVE")
    print("Durdurmak için CTRL+C")
    print("================================\n")

    while True:

        for name, process in processes:

            if process.poll() is not None:
                raise RuntimeError(
                    f"{name} durdu. Kod: {process.returncode}"
                )

        time.sleep(2)


if __name__ == "__main__":

    try:
        main()

    except KeyboardInterrupt:
        print("\n[REXWE] Kullanıcı tarafından durduruldu.")

    except Exception as error:
        print(f"\n[HATA] {error}")

    finally:
        stop_all()

