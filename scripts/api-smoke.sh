#!/bin/sh
# End-to-end smoke test of the HTTP API. Requires the API running on $BASE.
set -e
BASE=${BASE:-http://127.0.0.1:8000}
FILE=${1:-sample/enrolments_sample.csv}

echo "health:"
curl -fsS "$BASE/api/health"; echo

echo "preview:"
RESP=$(curl -fsS -X POST "$BASE/api/imports/preview" -F "file=@$FILE")
echo "$RESP"
ID=$(printf '%s' "$RESP" | sed -n 's/.*"batchId":"\([0-9a-f]*\)".*/\1/p')
echo "batch=$ID"

echo "rows (conflict):"
curl -fsS "$BASE/api/imports/$ID/rows?action=conflict&limit=2"; echo

echo "apply:"
curl -fsS -X POST "$BASE/api/imports/$ID/apply"; echo

echo "rejects.csv (first 3 lines):"
curl -fsS "$BASE/api/imports/$ID/rejects.csv" | head -3
