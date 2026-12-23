#!/bin/bash
# Runs inside a Grav site that has the plugin: bash user/plugins/domain-expiry/tests/run.sh
set -u
export DOMAIN_EXPIRY_REGISTRIES=http://127.0.0.1:8099/dns.json
here=$(cd "$(dirname "$0")" && pwd)
bad=0
ok() { if eval "$2"; then echo "ok   $1"; else echo "FAIL $1"; bad=1; fi; }
mails() { cat mails.txt 2>/dev/null | grep -c '^=====$'; }

rm -rf mails.txt days-* user/data/domain-expiry
python3 "$here/fake.py" & fake=$!
trap 'kill $fake 2> /dev/null' EXIT
sleep 1

config() { printf '%s\n' "enabled: true" "$@" > user/config/plugins/domain-expiry.yaml; bin/grav clearcache -q > /dev/null 2>&1; }
mkdir -p user/config/plugins
cat > user/config/plugins/email.yaml <<'Y'
enabled: true
from: site@example.org
to: owner@example.org
mailer:
  engine: smtp
  smtp: { server: 127.0.0.1, port: 8025, encryption: none, user: '', password: '' }
Y

config 'addresses: []'
bin/plugin domain-expiry check > out.txt 2>&1; code=$?
ok 'no address: says so' "grep -q 'no address to watch' out.txt && [ $code = 2 ]"

config 'addresses: [https://docs.github.com/en, www.python.org, www.nodate.com, www.bbc.co.uk, no-such-name-here.com, 127.0.0.1, localhost, "<b>x</b>"]' 'days: [30, 14, 7, 3, 1]' 'certificate_days: [1]'
bin/plugin domain-expiry check --fail-under=10 > out.txt 2>&1; code=$?
cat out.txt
ok 'the closest is first, by its domain' "grep -A9 'Address' out.txt | grep -m1 github | grep -q 'docs.github.com *github.com .*(5 days).*days)'"
ok 'exit code 1 under the limit' "[ $code = 1 ]"
bin/plugin domain-expiry check --fail-under=2 > /dev/null 2>&1
ok 'exit code 0 above it' "[ $? = 0 ]"
ok 'far date' "grep 'www.python.org *python.org' out.txt | grep -q '(200 days)'"
ok 'a private date' "grep '^ *www.nodate.com *nodate.com' out.txt | grep -q unpublished"
ok 'a name under co.uk' "grep 'www.bbc.co.uk *bbc.co.uk' out.txt | grep -q '(90 days)'"
ok 'an unknown name' "grep 'no-such-name-here.com' out.txt | grep -q 'unknown *none'"
ok 'no address without a domain' "! grep -qE '127.0.0.1|localhost|<b>' out.txt"

bin/grav scheduler --run=domain-expiry > out.txt 2>&1; cat out.txt
ok 'the scheduler sends one email' "[ $(mails) = 1 ]"
python3 - <<'P' > mail.txt
import email, email.policy
m = email.message_from_string(open('mails.txt', encoding='utf-8').read().split('\n=====\n')[0], policy=email.policy.default)
print('Subject:', m['subject']); print('To:', m['to']); print(m.get_body(('html', 'plain')).get_content())
P
grep -E 'Subject|To:|<li>' mail.txt
ok 'about the close domain, to the owner' "grep -q 'Subject: The domain github.com expires soon, days left: 5' mail.txt && grep -q 'To: owner@example.org' mail.txt"
ok 'and only that' "[ $(grep -c '<li>The domain' mail.txt) = 1 ]"
bin/grav scheduler --run=domain-expiry > /dev/null 2>&1
ok 'the same stage is not sent twice' "[ $(mails) = 1 ]"
echo 2 > days-github.com
bin/plugin domain-expiry check --mail > out.txt 2>&1
ok 'the next stage is' "[ $(mails) = 2 ] && grep -q 'Email sent about github.com' out.txt"
echo -1 > days-github.com
bin/plugin domain-expiry check --mail > /dev/null 2>&1
python3 - <<'P' > mail.txt
import email, email.policy
m = email.message_from_string(open('mails.txt', encoding='utf-8').read().split('\n=====\n')[-2], policy=email.policy.default)
print('Subject:', m['subject'])
P
cat mail.txt
ok 'so is the end' "[ $(mails) = 3 ] && grep -q 'github.com has expired' mail.txt"
echo 365 > days-github.com
bin/plugin domain-expiry check --mail > /dev/null 2>&1
echo 6 > days-github.com
bin/plugin domain-expiry check --mail > /dev/null 2>&1
ok 'after a renewal it starts again' "[ $(mails) = 4 ]"

kill $fake; sleep 1
bin/grav clearcache -q > /dev/null 2>&1
bin/plugin domain-expiry check > out.txt 2>&1
ok 'a registry that is down does not erase the date' "grep 'docs.github.com' out.txt | grep -q '(6 days)'"
ok 'nothing in the log about a crash' "! grep -riE 'fatal|uncaught|deprecated|undefined' logs/*.log | grep -i 'domain-expiry\|DomainExpiry'"

echo '--- the real registries'
unset DOMAIN_EXPIRY_REGISTRIES
rm -rf user/data/domain-expiry
config 'addresses: [arabyhost.com, getgrav.org, bbc.co.uk, expired.badssl.com]'
# Other people's servers: one that does not answer is asked again.
for try in 1 2 3; do
  bin/plugin domain-expiry check > out.txt 2>&1
  grep -qE 'none|unreachable' out.txt || break
  sleep 5
done
cat out.txt
ok 'real dates' "[ $(grep -cE '^ *(arabyhost.com|getgrav.org|bbc.co.uk) .*20[23][0-9]-.*20[23][0-9]-' out.txt) = 3 ]"
ok 'an expired certificate is read' "grep expired.badssl.com out.txt | grep -q '(-[0-9]* days)'"
exit $bad
