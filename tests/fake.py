"""A registry and a mail server for the tests. Every email received is added to mails.txt."""
import http.server, json, socketserver, sys, threading, time

DAYS = {'github.com': 5, 'python.org': 200, 'bbc.co.uk': 90}


class Registry(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        name = self.path.rsplit('/', 1)[-1]
        if self.path == '/dns.json':
            code, body = 200, {'services': [[['com', 'org', 'uk'], ['http://127.0.0.1:8099/']], [['down'], ['http://127.0.0.1:1/']]]}
        elif name in DAYS:
            try:
                left = int(open('days-' + name).read())
            except OSError:
                left = DAYS[name]
            when = time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime(time.time() + left * 86400 + 3600))
            code, body = 200, {'objectClassName': 'domain', 'events': [{'eventAction': 'registration', 'eventDate': '2007-10-09T18:20:50Z'}, {'eventAction': 'expiration', 'eventDate': when}]}
        elif name in ('nodate.com', 'co.uk'):
            code, body = 200, {'objectClassName': 'domain', 'events': []}
        else:
            code, body = 404, {'errorCode': 404}
        data = json.dumps(body).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/rdap+json')
        self.send_header('Content-Length', str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def log_message(self, *a):
        pass


class Mail(socketserver.StreamRequestHandler):
    def handle(self):
        say = lambda s: self.wfile.write(s.encode() + b'\r\n')
        say('220 test')
        inside, lines = False, []
        for raw in self.rfile:
            line = raw.decode('utf-8', 'replace').rstrip('\r\n')
            if inside:
                if line == '.':
                    inside = False
                    open('mails.txt', 'a', encoding='utf-8').write('\n'.join(lines) + '\n=====\n')
                    say('250 ok')
                else:
                    lines.append(line)
                continue
            word = line[:4].upper()
            if word == 'DATA':
                inside, lines = True, []
                say('354 go on')
            elif word == 'QUIT':
                say('221 bye')
                return
            else:
                say('250 ok')


socketserver.TCPServer.allow_reuse_address = True
threading.Thread(target=http.server.ThreadingHTTPServer(('127.0.0.1', 8099), Registry).serve_forever, daemon=True).start()
socketserver.ThreadingTCPServer(('127.0.0.1', 8025), Mail).serve_forever()
