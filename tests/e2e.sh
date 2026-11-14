#!/usr/bin/env bash
# End-to-end test of the JIMS site (35 checks). Run against a freshly loaded sql/schema.sql:
#   php -S 127.0.0.1:8091 -t .        (in another terminal)
#   MYSQL_PWD=yourpassword bash tests/e2e.sh
# Optional: BASE_URL, MYSQL (path to mysql client), DB_USER, DB_NAME.
B=${BASE_URL:-http://127.0.0.1:8091}
J=$(mktemp)
M="${MYSQL:-mysql} -u ${DB_USER:-root} ${DB_NAME:-jims_db} -N -e"
pass=0; fail=0
check() { if [ "$1" = "ok" ]; then pass=$((pass+1)); echo "PASS $2"; else fail=$((fail+1)); echo "FAIL $2"; fi; }
has() { grep -q -- "$2" <<<"$1" && echo ok || echo no; }
token() { grep -o 'name="csrf" value="[^"]*"' <<<"$1" | head -1 | sed 's/.*value="//; s/"$//'; }

for p in index.php pages/report.php pages/track.php pages/about.php pages/contact.php pages/admin.php; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -c $J -b $J "$B/$p")
  check $([ "$code" = 200 ] && echo ok || echo no) "GET $p -> $code"
done

home=$(curl -s "$B/index.php")
check $(has "$home" 'Requests logged') "home shows live stats"
check $( [ "$(has "$home" "Database Connected")" = no ] && echo ok || echo no) "home no longer prints debug text"

# --- report: invalid input is rejected and nothing saved
before=$($M "SELECT COUNT(*) FROM maintenance_request")
page=$(curl -s -c $J -b $J "$B/pages/report.php"); t=$(token "$page")
out=$(curl -s -c $J -b $J --data-urlencode "csrf=$t" -d "first_name=A1&last_name=Smith&phone=123&email=bad&asset_id=101&issue_type=Water+Leak&priority=High&description=short" "$B/pages/report.php")
check $(has "$out" 'Phone number: 10 digits') "invalid report shows errors"
check $(has "$out" 'matches the selected asset') "issue type must match asset"
after=$($M "SELECT COUNT(*) FROM maintenance_request")
check $([ "$before" = "$after" ] && echo ok || echo no) "invalid report not saved"

# --- report: valid input creates citizen + request
out=$(curl -s -c $J -b $J --data-urlencode "csrf=$t" -d "first_name=Zanele&last_name=Test&phone=0799990001&email=zanele.test@example.com&asset_id=107&issue_type=Streetlight+Failure&priority=High" --data-urlencode "description=Streetlight off for three nights near the corner." "$B/pages/report.php")
check $(has "$out" 'Request submitted') "valid report saved"
rid=$(grep -o 'reference number is <strong>#[0-9]*' <<<"$out" | grep -o '[0-9]*$')
echo "   new request id: $rid"
row=$($M "SELECT DepartmentID, Status FROM maintenance_request WHERE RequestID=$rid")
check $([ "$row" = "$(printf '2\tPending')" ] && echo ok || echo no) "streetlight routed to Electricity, status Pending ($row)"

# duplicate same day
out=$(curl -s -c $J -b $J --data-urlencode "csrf=$t" -d "first_name=Zanele&last_name=Test&phone=0799990001&asset_id=107&issue_type=Streetlight+Failure&priority=High" --data-urlencode "description=Streetlight off for three nights near the corner." "$B/pages/report.php")
check $(has "$out" 'already reported this issue') "duplicate report blocked"

# missing csrf
code=$(curl -s -o /dev/null -w '%{http_code}' -c $J -b $J -d "first_name=X" "$B/pages/report.php")
check $([ "$code" = 400 ] && echo ok || echo no) "POST without CSRF token rejected ($code)"

# XSS is escaped
out=$(curl -s -c $J -b $J --data-urlencode "csrf=$t" -d "first_name=Zanele&last_name=Test&phone=0799990001&asset_id=101&issue_type=Pothole&priority=Low" --data-urlencode "description=<script>alert(1)</script> big hole" "$B/pages/report.php")
xid=$(grep -o 'reference number is <strong>#[0-9]*' <<<"$out" | grep -o '[0-9]*$')
tr=$(curl -s "$B/pages/track.php?id=$xid&phone=0799990001")
check $( [ "$(has "$tr" '&lt;script&gt;alert(1)')" = ok ] && [ "$(has "$tr" '<script>alert(1)')" = no ] && echo ok || echo no) "description is HTML-escaped"

# --- track
tr=$(curl -s "$B/pages/track.php?id=$rid&phone=0799990001")
check $(has "$tr" 'Streetlight Failure') "track with right phone shows request"
check $(has "$tr" 'No technician assigned yet') "track shows no technician yet"
tr=$(curl -s "$B/pages/track.php?id=$rid&phone=0711111111")
check $(has "$tr" 'No request found') "track with wrong phone hides request"

# --- admin
code=$(curl -s -o /dev/null -w '%{http_code}' -c $J -b $J "$B/pages/admin_request.php?id=$rid")
check $([ "$code" = 302 ] && echo ok || echo no) "admin request page needs login ($code)"
page=$(curl -s -c $J -b $J "$B/pages/admin.php"); t=$(token "$page")
out=$(curl -s -c $J -b $J --data-urlencode "csrf=$t" -d "password=wrong" "$B/pages/admin.php")
check $(has "$out" 'Wrong password') "wrong admin password rejected"
curl -s -o /dev/null -c $J -b $J --data-urlencode "csrf=$t" -d "password=jims-demo-2026" "$B/pages/admin.php"
dash=$(curl -s -c $J -b $J "$B/pages/admin.php")
check $(has "$dash" 'Staff dashboard') "admin login works"
check $(has "$dash" 'Workload and cost per department') "dashboard report shown"
check $(has "$dash" 'count_pending_requests') "stored procedure result shown"
f=$(curl -s -c $J -b $J "$B/pages/admin.php?status=Pending")
check $(has "$f" "admin_request.php?id=$rid\"") "filter by Pending includes new request"
t=$(token "$dash")

# wrong-department technician is refused (tech 1 is Water)
out=$(curl -s -L -c $J -b $J --data-urlencode "csrf=$t" -d "action=assign&technician_id=1" "$B/pages/admin_request.php?id=$rid")
check $(has "$out" 'Choose a technician from the Electricity') "wrong-department technician refused"

# assign Electricity tech 2 via stored procedure
out=$(curl -s -L -c $J -b $J --data-urlencode "csrf=$t" -d "action=assign&technician_id=2" "$B/pages/admin_request.php?id=$rid")
check $(has "$out" 'Technician assigned') "technician assigned"
st=$($M "SELECT Status FROM maintenance_request WHERE RequestID=$rid")
check $([ "$st" = Assigned ] && echo ok || echo no) "procedure set status Assigned ($st)"

# log partial repair -> In Progress
out=$(curl -s -L -c $J -b $J --data-urlencode "csrf=$t" -d "action=repair&technician_id=2&cost=120.50&completion=Pending+Follow-up" --data-urlencode "notes=Replaced the fuse, needs new lamp." "$B/pages/admin_request.php?id=$rid")
st=$($M "SELECT Status FROM maintenance_request WHERE RequestID=$rid")
check $([ "$st" = "In Progress" ] && echo ok || echo no) "partial repair -> In Progress ($st)"

# log completed repair -> trigger marks Completed
out=$(curl -s -L -c $J -b $J --data-urlencode "csrf=$t" -d "action=repair&technician_id=2&cost=480&completion=Completed" --data-urlencode "notes=New lamp fitted and tested." "$B/pages/admin_request.php?id=$rid")
st=$($M "SELECT Status FROM maintenance_request WHERE RequestID=$rid")
check $([ "$st" = Completed ] && echo ok || echo no) "trigger completed the request ($st)"
as=$($M "SELECT AssignmentStatus, CompletionDate IS NOT NULL FROM technician_assignment WHERE RequestID=$rid")
check $([ "$as" = "$(printf 'Completed\t1')" ] && echo ok || echo no) "assignment completed with date"

# status change
out=$(curl -s -L -c $J -b $J --data-urlencode "csrf=$t" -d "action=status&status=Needs+Follow-up" "$B/pages/admin_request.php?id=$rid")
st=$($M "SELECT Status FROM maintenance_request WHERE RequestID=$rid")
check $([ "$st" = "Needs Follow-up" ] && echo ok || echo no) "manual status change ($st)"

# citizen sees history (but not the cost)
tr=$(curl -s "$B/pages/track.php?id=$rid&phone=0799990001")
check $(has "$tr" 'New lamp fitted and tested') "citizen sees repair notes"
check $( [ "$(has "$tr" '480')" = no ] && echo ok || echo no) "citizen does not see repair cost"

# logout
curl -s -o /dev/null -c $J -b $J --data-urlencode "csrf=$t" -d "logout=1" "$B/pages/admin.php"
code=$(curl -s -o /dev/null -w '%{http_code}' -c $J -b $J "$B/pages/admin_request.php?id=$rid")
check $([ "$code" = 302 ] && echo ok || echo no) "logout works ($code)"

echo "----- $pass passed, $fail failed"
rm -f $J
