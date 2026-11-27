-- Invarian data setelah generator transaksi demo. Semua query harus mengembalikan 0.
SELECT 'roll ledger != remaining' AS chk, COUNT(*) AS bad FROM (
  SELECT r.id FROM rolls r LEFT JOIN inventory_movements m ON m.roll_id = r.id
  WHERE r.status <> 'in_transit' GROUP BY r.id, r.remaining_length HAVING ROUND(COALESCE(SUM(m.qty), 0), 3) <> ROUND(r.remaining_length, 3)) x
UNION ALL
SELECT 'pcs ledger != balance', COUNT(*) FROM (
  SELECT b.branch_id, b.variant_id FROM inventory_balances b
  LEFT JOIN inventory_movements m ON m.branch_id = b.branch_id AND m.variant_id = b.variant_id AND m.roll_id IS NULL AND m.uom = 'pcs'
  GROUP BY b.branch_id, b.variant_id, b.qty HAVING ROUND(COALESCE(SUM(m.qty), 0), 3) <> ROUND(b.qty, 3)) y
UNION ALL
SELECT 'negative roll', COUNT(*) FROM rolls WHERE remaining_length < 0
UNION ALL
SELECT 'negative pcs', COUNT(*) FROM inventory_balances WHERE qty < 0
UNION ALL
SELECT 'sale payments < total', COUNT(*) FROM (
  SELECT s.id FROM sales s LEFT JOIN payments p ON p.sale_id = s.id GROUP BY s.id, s.total, s.change_amount
  HAVING ROUND(SUM(p.amount) - s.change_amount, 2) <> ROUND(s.total, 2)) z
UNION ALL
SELECT 'sale lines != subtotal', COUNT(*) FROM (
  SELECT s.id FROM sales s JOIN sale_lines l ON l.sale_id = s.id GROUP BY s.id, s.subtotal HAVING ROUND(SUM(l.line_total), 2) <> ROUND(s.subtotal, 2)) w
UNION ALL
SELECT 'receivable paid > amount', COUNT(*) FROM receivables WHERE paid_amount > amount + 0.001
UNION ALL
SELECT 'payable paid > amount', COUNT(*) FROM payables WHERE paid_amount > amount + 0.001
UNION ALL
SELECT 'open shift > 1 per cashier', COUNT(*) FROM (SELECT user_id FROM cashier_shifts WHERE status = 'open' GROUP BY user_id HAVING COUNT(*) > 1) v
UNION ALL
SELECT 'line without cost', COUNT(*) FROM sale_lines WHERE unit_cost IS NULL;
