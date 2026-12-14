#!/bin/sh
# Smoke test of the MCP stdio server: preview then apply with the issued token.
set -e
FILE=${1:-sample/enrolments_sample.csv}

printf '%s\n' \
  '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}' \
  '{"jsonrpc":"2.0","id":2,"method":"tools/list","params":{}}' \
  "{\"jsonrpc\":\"2.0\",\"id\":3,\"method\":\"tools/call\",\"params\":{\"name\":\"preview_import\",\"arguments\":{\"file\":\"$FILE\"}}}" \
  | php mcp/server.php
