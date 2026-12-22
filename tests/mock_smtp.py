import socket
import sys

def run_server():
    server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    server.bind(('127.0.0.1', 1025))
    server.listen(1)
    print("READY", flush=True)

    conn, addr = server.accept()
    conn.sendall(b"220 127.0.0.1 Simple Mock SMTP Service Ready\r\n")

    in_data = False
    auth_step = 0

    while True:
        data = conn.recv(4096)
        if not data:
            break
        text = data.decode("utf-8", errors="ignore")
        if in_data:
            if "\r\n.\r\n" in text or text.endswith("\r\n.\r\n") or text.strip() == ".":
                in_data = False
                conn.sendall(b"250 2.0.0 OK message queued\r\n")
            continue

        for line in text.split("\r\n"):
            line = line.strip()
            if not line:
                continue
            cmd = line[:4].upper()
            if cmd in ("EHLO", "HELO"):
                conn.sendall(b"250-127.0.0.1\r\n250-AUTH LOGIN PLAIN\r\n250-PIPELINING\r\n250 8BITMIME\r\n")
            elif cmd == "AUTH":
                if "PLAIN" in line.upper():
                    conn.sendall(b"235 2.7.0 Authentication successful\r\n")
                else:
                    auth_step = 1
                    conn.sendall(b"334 VXNlcm5hbWU6\r\n")
            elif auth_step == 1:
                auth_step = 2
                conn.sendall(b"334 UGFzc3dvcmQ6\r\n")
            elif auth_step == 2:
                auth_step = 0
                conn.sendall(b"235 2.7.0 Authentication successful\r\n")
            elif cmd in ("MAIL", "RCPT", "RSET"):
                conn.sendall(b"250 2.1.0 OK\r\n")
            elif cmd == "DATA":
                in_data = True
                conn.sendall(b"354 Start mail input; end with <CRLF>.<CRLF>\r\n")
            elif cmd == "QUIT":
                conn.sendall(b"221 2.0.0 Bye\r\n")
                conn.close()
                server.close()
                print("DONE", flush=True)
                return

if __name__ == '__main__':
    run_server()
