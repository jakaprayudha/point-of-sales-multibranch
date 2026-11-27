#!/bin/bash
# Ukur waktu muat halaman berat (server uji harus jalan). Pemakaian: tests/bench.sh [label]
source "$(dirname "$0")/lib.sh"
login h andi.w 'AndiHO#20261'
login r rina.bdg 'RinaCab#2026'
login w wawan.gdg 'WawanGdg#2026'
pages=(
  "h /app/dashboard"
  "h /app/reports/sales?range=ytd"
  "h /app/reports/sales?tab=product&range=ytd"
  "h /app/reports/sales?tab=detail&range=ytd"
  "h /app/reports/margin?tab=category&range=ytd"
  "h /app/reports/margin?tab=day&range=ytd"
  "h /app/reports/branches?range=ytd"
  "h /app/reports/inventory?tab=slow&range=90d"
  "h /app/reports/inventory?tab=suppliers&range=ytd"
  "h /app/inventory/overview"
  "h /app/finance/journal?range=30d"
  "r /app/overview/cabang"
  "r /app/inventory/forecast"
  "w /app/warehouse/cycle"
  "h /app/admin/audit"
)
for p in "${pages[@]}"; do
  u=${p%% *}; path=${p#* }
  best=99
  for i in 1 2; do
    t=$(curl -s -b "$(jar $u)" -o /dev/null -w '%{time_total}' "$B$path")
    best=$(python3 -c "print(min($best, $t))")
  done
  printf '%-50s %6.2f s\n' "$path" "$best"
done
