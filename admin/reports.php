<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Reports Module (admin/reports.php)
 * ============================================================================
 * 
 * Boggan waa xarunta warbixinnada (reports center).
 * Wuxuu muujiyaa 7 nooc oo warbixin ah oo la filter-gareeyo.
 * 
 * REPORT TYPES:
 * 1. orders: Order-yada - customer, type, status, charges, paid, balance
 * 2. customer_payments: Lacag bixinnadii macaamiisha (IN payments)
 * 3. customer_order_credit: Lacagta lagu apply-gareeyay orders-ka
 * 4. payables: Supplier payables - original, paid, remaining
 * 5. purchases: Water purchases - qty, cost, source
 * 6. expenses: Driver expenses - requested, approved, paid
 * 7. ledger: General ledger - IN/OUT with running balance
 * 8. sources: Water sources summary - purchase totals, payable remaining
 * 
 * EXPORT: CSV (always available), PDF (requires dompdf library)
 * 
 * FILTERS: Date range, status, type, customer, method, account, source, etc.
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';
$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}
$dompdfAvailable = class_exists('\Dompdf\Dompdf');
$report = $_GET['report'] ?? 'orders';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';
$type = $_GET['type'] ?? '';
$customerId = $_GET['customer_id'] ?? '';
$customerSearch = trim((string)($_GET['customer_search'] ?? ''));
$methodId = $_GET['payment_method_id'] ?? '';
$accountId = $_GET['company_account_id'] ?? '';
$sourceId = $_GET['water_source_id'] ?? '';
$orderId = $_GET['order_id'] ?? '';
$employeeId = $_GET['employee_id'] ?? '';

$reportRows = [];
$reportHeaders = [];
$summaryCards = [];
$customerSearchError = '';

/**
 * Format cells for exports (especially Excel-friendly CSV dates).
 */
function report_format_cell(string $key, $value): string {
    if ($value === null) {
        return '';
    }
    $raw = (string)$value;
    if ($raw === '') {
        return '';
    }
    if (preg_match('/(date|_at)$/i', $key)) {
        $ts = strtotime($raw);
        if ($ts !== false) {
            // Prefix apostrophe so Excel treats it as text (avoids #### rendering).
            return "'" . date('Y-m-d H:i', $ts);
        }
    }
    $moneyHints = ['amount', 'paid', 'balance', 'cost', 'charge', 'total', 'remaining'];
    $skipMoneyHints = ['id', 'no', 'date', 'status', 'type', 'direction', 'account', 'customer', 'source', 'method', 'ref'];
    $lowerKey = strtolower($key);
    $isMoneyColumn = false;
    foreach ($moneyHints as $hint) {
        if (strpos($lowerKey, $hint) !== false) {
            $isMoneyColumn = true;
            break;
        }
    }
    foreach ($skipMoneyHints as $hint) {
        if ($hint !== 'balance' && strpos($lowerKey, $hint) !== false) {
            $isMoneyColumn = false;
            break;
        }
    }
    if ($isMoneyColumn && is_numeric(str_replace(',', '', $raw))) {
        return number_format((float)str_replace(',', '', $raw), 2, '.', '');
    }
    if ($raw === 'Well') {
        return 'Ceel';
    }
    return $raw;
}

/**
 * Compute totals for important numeric report columns.
 */
function report_column_totals(array $rows): array {
    if (!$rows) {
        return [];
    }
    $totalHints = [
        'amount', 'charge', 'paid', 'balance', 'cost', 'total', 'remaining',
        'quantity', 'qty', 'purchase_total', 'payable_remaining', 'running_balance'
    ];
    $skipHints = ['id', 'no', 'date', 'status', 'type', 'direction', 'account', 'customer', 'source', 'method', 'ref'];
    $totals = [];
    foreach ($rows as $row) {
        foreach ($row as $key => $value) {
            $k = strtolower((string)$key);
            $isTotalColumn = false;
            foreach ($totalHints as $hint) {
                if (strpos($k, $hint) !== false) { $isTotalColumn = true; break; }
            }
            if (!$isTotalColumn) { continue; }
            foreach ($skipHints as $hint) {
                if (strpos($k, $hint) !== false && $hint !== 'balance') { $isTotalColumn = false; break; }
            }
            if (!$isTotalColumn) { continue; }
            $num = (float)str_replace(',', '', (string)$value);
            if (!isset($totals[$key])) { $totals[$key] = 0.0; }
            $totals[$key] += $num;
        }
    }
    return $totals;
}

if ($report === 'orders') {
    // Resolve customer_search (name/code/phone) -> customer_id
    if ($customerSearch !== '') {
        $like = '%' . $customerSearch . '%';
        $custStmt = $pdo->prepare("SELECT customer_id FROM customers WHERE full_name LIKE ? OR customer_code LIKE ? OR phone LIKE ? LIMIT 3");
        $custStmt->execute([$like, $like, $like]);
        $matches = $custStmt->fetchAll();
        if (count($matches) === 1) {
            $customerId = (string)$matches[0]['customer_id'];
        } elseif (count($matches) === 0) {
            $customerSearchError = 'No customer found for "' . htmlspecialchars($customerSearch, ENT_QUOTES, 'UTF-8') . '".';
        } else {
            $customerSearchError = 'Customer search matched multiple customers. Please type a more specific name, code, or phone.';
        }
    }

    if ($customerSearchError !== '') {
        $reportRows = [];
        $reportHeaders = ['Message'];
        $summaryCards = [];
    } else {
        $where = ["DATE(o.order_date) BETWEEN ? AND ?"];
        $params = [$from, $to];
        if ($status !== '') { $where[] = "o.order_status=?"; $params[] = $status; }
        if ($type !== '') { $where[] = "o.order_type=?"; $params[] = $type; }
        if ($customerId !== '') { $where[] = "o.customer_id=?"; $params[] = (int)$customerId; }
        $sqlWhere = implode(' AND ', $where);
        $stmt = $pdo->prepare("SELECT o.order_no, c.full_name customer, o.order_type, o.order_status, o.water_charge_to_customer, o.delivery_charge_to_customer, o.paid_amount, o.balance_due, o.order_date FROM orders o JOIN customers c ON c.customer_id=o.customer_id WHERE $sqlWhere ORDER BY o.order_id DESC");
        $stmt->execute($params);
        $reportRows = $stmt->fetchAll();
        $reportHeaders = ['Order No', 'Customer', 'Type', 'Status', 'Water Charge', 'Delivery Charge', 'Paid', 'Balance', 'Date'];
        $summaryCards = [
            ['icon' => 'fi fi-rr-file-invoice', 'value' => count($reportRows), 'label' => 'Total Orders', 'color' => 'c1'],
            ['icon' => 'fi fi-rr-water', 'value' => array_sum(array_map(fn($r)=>(float)$r['water_charge_to_customer'],$reportRows)), 'display_value' => number_format(array_sum(array_map(fn($r)=>(float)$r['water_charge_to_customer'],$reportRows)),2), 'label' => 'Water Charges', 'color' => 'c2'],
            ['icon' => 'fi fi-rr-truck-side', 'value' => array_sum(array_map(fn($r)=>(float)$r['delivery_charge_to_customer'],$reportRows)), 'display_value' => number_format(array_sum(array_map(fn($r)=>(float)$r['delivery_charge_to_customer'],$reportRows)),2), 'label' => 'Delivery Charges', 'color' => 'c3'],
            ['icon' => 'fi fi-rr-money-check', 'value' => array_sum(array_map(fn($r)=>(float)$r['paid_amount'],$reportRows)), 'display_value' => number_format(array_sum(array_map(fn($r)=>(float)$r['paid_amount'],$reportRows)),2), 'label' => 'Collected', 'color' => 'c4'],
        ];
    }
} elseif ($report === 'customer_payments') {
    // Resolve customer_search (name/code/phone) -> customer_id
    if ($customerSearch !== '') {
        $like = '%' . $customerSearch . '%';
        $custStmt = $pdo->prepare("SELECT customer_id FROM customers WHERE full_name LIKE ? OR customer_code LIKE ? OR phone LIKE ? LIMIT 3");
        $custStmt->execute([$like, $like, $like]);
        $matches = $custStmt->fetchAll();
        if (count($matches) === 1) {
            $customerId = (string)$matches[0]['customer_id'];
        } elseif (count($matches) === 0) {
            $customerSearchError = 'No customer found for "' . htmlspecialchars($customerSearch, ENT_QUOTES, 'UTF-8') . '".';
        } else {
            $customerSearchError = 'Customer search matched multiple customers. Please type a more specific name, code, or phone.';
        }
    }

    if ($customerSearchError !== '') {
        $reportRows = [];
        $reportHeaders = ['Message'];
        $summaryCards = [];
    } else {
        $where = ["p.direction='IN'", "p.customer_id IS NOT NULL", "p.deleted_at IS NULL", "DATE(p.payment_date) BETWEEN ? AND ?"];
        $params = [$from, $to];
        if ($methodId !== '') { $where[] = "p.payment_method_id=?"; $params[] = (int)$methodId; }
        if ($customerId !== '') { $where[] = "p.customer_id=?"; $params[] = (int)$customerId; }
        $stmt = $pdo->prepare("SELECT p.payment_id, c.full_name customer, COALESCE(NULLIF(p.reference_type, ''), 'Customer Payment') AS reference_type, pm.method_name, p.amount, p.payment_date FROM payments p LEFT JOIN customers c ON c.customer_id=p.customer_id JOIN payment_methods pm ON pm.payment_method_id=p.payment_method_id WHERE " . implode(' AND ', $where) . " ORDER BY p.payment_id DESC");
        $stmt->execute($params);
        $reportRows = $stmt->fetchAll();
        $reportHeaders = ['Payment #', 'Customer', 'Type', 'Method', 'Amount', 'Date'];
        $customerPaymentTotal = array_sum(array_map(fn($r)=>(float)$r['amount'],$reportRows));
        $summaryCards = [['icon'=>'fi fi-rr-money-check','value'=>$customerPaymentTotal,'display_value'=>number_format($customerPaymentTotal,2),'label'=>'IN Total','color'=>'c2']];
    }
} elseif ($report === 'customer_order_credit') {
    // Resolve customer_search (name/code/phone) -> customer_id
    if ($customerSearch !== '') {
        $like = '%' . $customerSearch . '%';
        $custStmt = $pdo->prepare("SELECT customer_id FROM customers WHERE full_name LIKE ? OR customer_code LIKE ? OR phone LIKE ? LIMIT 3");
        $custStmt->execute([$like, $like, $like]);
        $matches = $custStmt->fetchAll();
        if (count($matches) === 1) {
            $customerId = (string)$matches[0]['customer_id'];
        } elseif (count($matches) === 0) {
            $customerSearchError = 'No customer found for "' . htmlspecialchars($customerSearch, ENT_QUOTES, 'UTF-8') . '".';
        } else {
            $customerSearchError = 'Customer search matched multiple customers. Please type a more specific name, code, or phone.';
        }
    }

    if ($customerSearchError !== '') {
        $reportRows = [];
        $reportHeaders = ['Message'];
        $summaryCards = [];
    } else {
        $where = [
            "o.order_status NOT IN ('Cancelled','Rejected')",
            "o.paid_amount > 0",
            "DATE(o.order_date) BETWEEN ? AND ?",
        ];
        $params = [$from, $to];
        if ($customerId !== '') { $where[] = "o.customer_id=?"; $params[] = (int)$customerId; }
        $stmt = $pdo->prepare("
            SELECT o.order_no,
                   c.full_name AS customer,
                   o.order_type,
                   o.customer_total_charge AS billed_amount,
                   o.paid_amount AS credit_applied,
                   o.balance_due AS debt_due,
                   o.payment_status,
                   o.order_date
            FROM orders o
            JOIN customers c ON c.customer_id = o.customer_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY o.order_id DESC
        ");
        $stmt->execute($params);
        $reportRows = $stmt->fetchAll();
        $reportHeaders = ['Order No', 'Customer', 'Type', 'Billed', 'Credit Applied', 'Debt Due', 'Payment Status', 'Date'];
        $creditAppliedTotal = array_sum(array_map(fn($r)=>(float)$r['credit_applied'],$reportRows));
        $summaryCards = [[
            'icon' => 'fi fi-rr-credit-card',
            'value' => $creditAppliedTotal,
            'display_value' => number_format($creditAppliedTotal, 2),
            'label' => 'Order Credit Applied',
            'color' => 'c2'
        ]];
    }
} elseif ($report === 'payments') {
    $where = ["p.deleted_at IS NULL", "DATE(p.payment_date) BETWEEN ? AND ?"];
    $params = [$from, $to];
    if ($customerSearch !== '') {
        $like = '%' . $customerSearch . '%';
        $where[] = "(c.full_name LIKE ? OR c.customer_code LIKE ? OR c.phone LIKE ? OR e.full_name LIKE ? OR p.reference_type LIKE ?)";
        array_push($params, $like, $like, $like, $like, $like);
    }
    $stmt = $pdo->prepare("
        SELECT p.payment_id,
               p.direction,
               p.reference_type,
               COALESCE(c.full_name, e.full_name, ws.source_name, '-') AS related_to,
               pm.method_name,
               p.amount,
               p.payment_date
        FROM payments p
        LEFT JOIN customers c ON c.customer_id = p.customer_id
        LEFT JOIN employees e ON e.employee_id = p.employee_id
        LEFT JOIN water_sources ws ON ws.water_source_id = p.water_source_id
        JOIN payment_methods pm ON pm.payment_method_id = p.payment_method_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.payment_id DESC
    ");
    $stmt->execute($params);
    $reportRows = $stmt->fetchAll();
    $reportHeaders = ['Payment #', 'Direction', 'Reference', 'Related To', 'Method', 'Amount', 'Date'];
    $inTotal = array_sum(array_map(fn($r) => $r['direction'] === 'IN' ? (float)$r['amount'] : 0, $reportRows));
    $outTotal = array_sum(array_map(fn($r) => $r['direction'] === 'OUT' ? (float)$r['amount'] : 0, $reportRows));
    $summaryCards = [
        ['icon' => 'fi fi-rr-credit-card', 'value' => count($reportRows), 'label' => 'Payments', 'color' => 'c1'],
        ['icon' => 'fi fi-rr-arrow-circle-up', 'value' => $inTotal, 'display_value' => number_format($inTotal, 2), 'label' => 'IN Total', 'color' => 'c2'],
        ['icon' => 'fi fi-rr-arrow-circle-down', 'value' => $outTotal, 'display_value' => number_format($outTotal, 2), 'label' => 'OUT Total', 'color' => 'c3'],
        ['icon' => 'fi fi-rr-chart-line-up', 'value' => $inTotal - $outTotal, 'display_value' => number_format($inTotal - $outTotal, 2), 'label' => 'Net', 'color' => 'c5'],
    ];
} elseif ($report === 'payables') {
    $stmt = $pdo->query("SELECT sp.supplier_payable_id, wp.purchase_no, ws.source_name, sp.original_amount, sp.paid_amount, sp.remaining_amount, sp.payable_status, sp.created_date FROM supplier_payables sp JOIN water_purchases wp ON wp.purchase_id=sp.purchase_id JOIN water_sources ws ON ws.water_source_id=sp.water_source_id ORDER BY sp.supplier_payable_id DESC");
    $reportRows = $stmt->fetchAll();
    $reportHeaders = ['Payable #', 'Purchase', 'Source', 'Original', 'Paid', 'Remaining', 'Status', 'Date'];
    $payableRemainingTotal = array_sum(array_map(fn($r)=>(float)$r['remaining_amount'],$reportRows));
    $summaryCards = [['icon'=>'fi fi-rr-coins','value'=>$payableRemainingTotal,'display_value'=>number_format($payableRemainingTotal,2),'label'=>'Remaining','color'=>'c3']];
} elseif ($report === 'purchases') {
    $where = ["1=1"];
    $params = [];
    if ($sourceId !== '') { $where[] = "wp.water_source_id=?"; $params[] = (int)$sourceId; }
    if ($orderId !== '') { $where[] = "wp.order_id=?"; $params[] = (int)$orderId; }
    if ($from !== '') { $where[] = "DATE(wp.purchase_date)>=?"; $params[] = $from; }
    if ($to !== '') { $where[] = "DATE(wp.purchase_date)<=?"; $params[] = $to; }
    $stmt = $pdo->prepare("SELECT wp.purchase_no, COALESCE(o.order_no, 'Standalone') as order_no, ws.source_name, wp.quantity_fuusto, wp.unit_cost, wp.total_cost, wp.paid_amount, wp.balance_due, wp.purchase_date FROM water_purchases wp LEFT JOIN orders o ON o.order_id=wp.order_id JOIN water_sources ws ON ws.water_source_id=wp.water_source_id WHERE " . implode(' AND ', $where) . " ORDER BY wp.purchase_id DESC");
    $stmt->execute($params);
    $reportRows = $stmt->fetchAll();
    $reportHeaders = ['Purchase No', 'Order', 'Source', 'Qty', 'Unit Cost', 'Total', 'Paid', 'Remaining', 'Date'];
} elseif ($report === 'expenses') {
    $where = ["1=1"];
    $params = [];
    if ($employeeId !== '') { $where[] = "de.employee_id=?"; $params[] = (int)$employeeId; }
    if ($status !== '') { $where[] = "de.status=?"; $params[] = $status; }
    if ($from !== '') { $where[] = "DATE(de.submitted_date)>=?"; $params[] = $from; }
    if ($to !== '') { $where[] = "DATE(de.submitted_date)<=?"; $params[] = $to; }
    $stmt = $pdo->prepare("SELECT de.expense_id, e.full_name employee, de.expense_type, de.amount_requested, de.approved_amount, de.paid_amount, de.status, de.submitted_date FROM driver_expenses de JOIN employees e ON e.employee_id=de.employee_id WHERE " . implode(' AND ', $where) . " ORDER BY de.expense_id DESC");
    $stmt->execute($params);
    $reportRows = $stmt->fetchAll();
    $reportHeaders = ['Expense #', 'Employee', 'Type', 'Requested', 'Approved', 'Paid', 'Status', 'Date'];
} elseif ($report === 'ledger') {
    $where = ["1=1"];
    $params = [];
    if ($from !== '') { $where[] = "DATE(p.payment_date)>=?"; $params[] = $from; }
    if ($to !== '') { $where[] = "DATE(p.payment_date)<=?"; $params[] = $to; }
    $stmt = $pdo->prepare("SELECT p.payment_id, p.direction, p.amount, p.reference_type, p.reference_id, p.payment_date FROM payments p WHERE " . implode(' AND ', $where) . " ORDER BY p.payment_date ASC, p.payment_id ASC");
    $stmt->execute($params);
    $running = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $running += $row['direction'] === 'IN' ? (float)$row['amount'] : -1 * (float)$row['amount'];
        $row['running_balance'] = $running;
        $reportRows[] = $row;
    }
    $reportHeaders = ['Payment #', 'Direction', 'Amount', 'Ref Type', 'Ref ID', 'Date', 'Running Balance'];
} else {
    $stmt = $pdo->query("SELECT ws.source_name, ws.source_type, COUNT(DISTINCT wp.purchase_id) purchase_count, COALESCE(SUM(DISTINCT wp.total_cost),0) purchase_total, COUNT(DISTINCT sp.supplier_payable_id) payable_count, COALESCE(SUM(DISTINCT sp.remaining_amount),0) payable_remaining FROM water_sources ws LEFT JOIN water_purchases wp ON wp.water_source_id=ws.water_source_id LEFT JOIN supplier_payables sp ON sp.water_source_id=ws.water_source_id GROUP BY ws.water_source_id, ws.source_name, ws.source_type ORDER BY ws.source_name");
    $reportRows = $stmt->fetchAll();
    $reportHeaders = ['Source', 'Type', 'Purchases', 'Purchase Total', 'Payables', 'Payable Remaining'];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $report . '-report.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $reportHeaders);
    foreach ($reportRows as $row) {
        $formattedRow = [];
        foreach ($row as $key => $value) {
            $formattedRow[] = report_format_cell((string)$key, $value);
        }
        fputcsv($out, $formattedRow);
    }
    $totals = report_column_totals($reportRows);
    if ($totals) {
        $totalRow = [];
        $keys = array_keys($reportRows[0] ?? []);
        foreach ($keys as $idx => $key) {
            if ($idx === 0) {
                $totalRow[] = 'TOTAL';
            } elseif (isset($totals[$key])) {
                $totalRow[] = number_format((float)$totals[$key], 2, '.', '');
            } else {
                $totalRow[] = '';
            }
        }
        fputcsv($out, $totalRow);
    }
    fclose($out);
    exit();
}

if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    if ($dompdfAvailable) {
        $reportTitle = ucwords(str_replace('_', ' ', $report)) . ' Report';
        $systemName = 'Sahal Water Delivery';
        $generatedDate = date('Y-m-d H:i:s');
        $logoPath = __DIR__ . '/../assets/img/logo.png';
        $logoHtml = '';
        if (extension_loaded('gd') && is_file($logoPath)) {
            $logoData = base64_encode((string)file_get_contents($logoPath));
            $logoHtml = '<img class="logo" src="data:image/png;base64,' . $logoData . '" alt="System Logo">';
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>
            body{font-family: DejaVu Sans, Arial, sans-serif; font-size:12px; color:#222;}
            .pdf-header{border-bottom:2px solid #0f766e; padding-bottom:10px; margin-bottom:14px;}
            .header-row{width:100%;}
            .left{display:inline-block; width:74%; vertical-align:top;}
            .right{display:inline-block; width:25%; vertical-align:top; text-align:right;}
            .logo{height:24px; width:24px; object-fit:contain; display:block; margin-left:auto; margin-bottom:6px; border-radius:50%;}
            .system-name{font-size:18px; font-weight:700; color:#0f766e; vertical-align:middle;}
            .meta{font-size:11px; color:#555; margin-top:6px;}
            .report-title{margin-top:8px; font-size:15px; font-weight:700;}
            table{border-collapse:collapse; width:100%;}
            th,td{border:1px solid #cbd5e1; padding:6px; text-align:left;}
            th{background:#f1f5f9; font-weight:700;}
            .empty{padding:12px; color:#666;}
        </style></head><body>';
        $html .= '<div class="pdf-header"><div class="header-row"><div class="left">'
            . '<span class="system-name">' . htmlspecialchars($systemName) . '</span>'
            . '<div class="report-title">' . htmlspecialchars($reportTitle) . '</div>'
            . '<div class="meta">Date Range: ' . htmlspecialchars($from) . ' to ' . htmlspecialchars($to) . '</div>'
            . '</div><div class="right">' . $logoHtml . '<div class="meta">Generated: ' . htmlspecialchars($generatedDate) . '</div></div></div></div>';
        $html .= "<table><thead><tr>";
        foreach ($reportHeaders as $h) { $html .= '<th>' . htmlspecialchars($h) . '</th>'; }
        $html .= '</tr></thead><tbody>';
        if ($reportRows) {
            $totals = report_column_totals($reportRows);
            foreach ($reportRows as $row) {
                $html .= '<tr>';
                foreach ($row as $key => $cell) {
                    $html .= '<td>' . htmlspecialchars(report_format_cell((string)$key, $cell)) . '</td>';
                }
                $html .= '</tr>';
            }
            if ($totals) {
                $html .= '<tr>';
                $colIndex = 0;
                foreach (array_keys($reportRows[0]) as $key) {
                    if ($colIndex === 0) {
                        $html .= '<td><strong>TOTAL</strong></td>';
                    } elseif (isset($totals[$key])) {
                        $html .= '<td><strong>' . number_format((float)$totals[$key], 2) . '</strong></td>';
                    } else {
                        $html .= '<td></td>';
                    }
                    $colIndex++;
                }
                $html .= '</tr>';
            }
        } else {
            $html .= '<tr><td class="empty" colspan="' . count($reportHeaders) . '">No report data found for selected filters.</td></tr>';
        }
        $html .= '</tbody></table>';
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $report . '-report.pdf"');
        echo $dompdf->output();
        exit();
    } else {
        admin_set_flash('error', 'PDF export failed: dompdf is not installed. Install it first, then retry.');
        $query = $_GET;
        unset($query['export']);
        header('Location: /biyo-system/admin/reports?' . http_build_query($query));
        exit();
    }
}

$customers = $pdo->query("SELECT customer_id, full_name FROM customers ORDER BY full_name")->fetchAll();
$methods = admin_active_payment_methods($pdo);
$accounts = $pdo->query("SELECT account_id, account_name FROM company_accounts ORDER BY account_name")->fetchAll();
$sources = $pdo->query("SELECT water_source_id, source_name FROM water_sources ORDER BY source_name")->fetchAll();
$orders = $pdo->query("SELECT order_id, order_no FROM orders ORDER BY order_id DESC")->fetchAll();
$employees = $pdo->query("SELECT employee_id, full_name FROM employees ORDER BY full_name")->fetchAll();
$customerOptions = ['' => 'All']; foreach ($customers as $c) { $customerOptions[$c['customer_id']] = $c['full_name']; }
$methodOptions = ['' => 'All']; foreach ($methods as $m) { $methodOptions[$m['payment_method_id']] = $m['method_name']; }
$accountOptions = ['' => 'All']; foreach ($accounts as $a) { $accountOptions[$a['account_id']] = $a['account_name']; }
$sourceOptions = ['' => 'All']; foreach ($sources as $s) { $sourceOptions[$s['water_source_id']] = $s['source_name']; }
$orderOptions = ['' => 'All']; foreach ($orders as $o) { $orderOptions[$o['order_id']] = $o['order_no']; }
$employeeOptions = ['' => 'All']; foreach ($employees as $e) { $employeeOptions[$e['employee_id']] = $e['full_name']; }
$reportTypeOptions = [
    'orders' => 'Orders',
    'payments' => 'Payments',
    'customer_payments' => 'Customer Payments Received',
    'customer_order_credit' => 'Customer Order Credit',
    'payables' => 'Payables',
    'purchases' => 'Purchases',
    'expenses' => 'Fuel and Maintenance Expenses',
    'ledger' => 'Ledger',
    'sources' => 'Source',
];

ob_start();
if (!$summaryCards) {
    $summaryCards = [['icon' => 'fi fi-rr-chart-line-up', 'value' => count($reportRows), 'label' => 'Rows', 'color' => 'c1']];
}
echo ui_summary_cards($summaryCards);
$baseExportQuery = [
    'report' => $report,
    'from' => $from,
    'to' => $to,
    'customer_search' => $customerSearch,
];
$baseExportQuery = array_filter($baseExportQuery, fn($v) => $v !== '' && $v !== null);
?>
<section class="card report-shell">
    <h3>Reports Module</h3>
    <p class="muted report-subtitle">Filter data, then export in CSV or PDF.</p>
    <form class="ui-form report-form" method="GET">
        <?php echo ui_select('report', 'Report Type', $reportTypeOptions, $report, true); ?>
        <?php echo ui_input('from', 'From Date', 'date', $from); ?>
        <?php echo ui_input('to', 'To Date', 'date', $to); ?>
        <?php echo ui_input('customer_search', 'Customer (name/code/phone)', 'text', $customerSearch, 'Type customer name, code, or phone', false); ?>
        <div class="ui-full report-actions">
            <div class="report-actions-left">
                <?php echo ui_button('Apply Filters', 'apply_filters'); ?>
            </div>
            <div class="report-actions-right">
                <a class="report-icon-btn" href="/biyo-system/admin/reports?<?php echo htmlspecialchars(http_build_query(array_merge($baseExportQuery, ['export' => 'csv']))); ?>" title="Export CSV" aria-label="Export CSV"><i class="fi fi-rr-file-csv"></i></a>
                <a class="report-icon-btn <?php echo $dompdfAvailable ? '' : 'disabled'; ?>" href="/biyo-system/admin/reports?<?php echo htmlspecialchars(http_build_query(array_merge($baseExportQuery, ['export' => 'pdf']))); ?>" title="Export PDF" aria-label="Export PDF"><i class="fi fi-rr-file-pdf"></i></a>
            </div>
        </div>
    </form>
    <?php if ($customerSearchError !== ''): ?>
        <div class="ui-full" style="margin-top: 10px;">
            <p class="muted" style="color: var(--danger); font-weight: 700;"><?php echo htmlspecialchars($customerSearchError, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    <?php endif; ?>
</section>
<?php if (!$dompdfAvailable): ?>
<section class="card"><p>PDF ma shaqeynayo sababtoo ah `dompdf` lama rakibin. Ku rakib: <code>composer require dompdf/dompdf</code> (ama Composer haddii uusan ku jirin system-kaaga), kadib PDF download wuu shaqeyn doonaa.</p></section>
<?php endif; ?>
<section class="card report-results-card"><h3><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $report))); ?> Report</h3>
<table><thead><tr><?php foreach ($reportHeaders as $h): ?><th><?php echo htmlspecialchars($h); ?></th><?php endforeach; ?></tr></thead><tbody>
<?php if (!$reportRows): ?><tr><td colspan="<?php echo count($reportHeaders); ?>">No report data found for selected filters.</td></tr><?php endif; ?>
<?php foreach ($reportRows as $r): ?><tr><?php foreach (array_values($r) as $cell): ?><td><?php echo $cell === 'Well' ? 'Ceel' : htmlspecialchars((string)$cell); ?></td><?php endforeach; ?></tr><?php endforeach; ?>
<?php $pageTotals = report_column_totals($reportRows); ?>
<?php if ($reportRows && $pageTotals): ?>
    <tr>
        <?php $i = 0; foreach (array_keys($reportRows[0]) as $k): ?>
            <?php if ($i === 0): ?>
                <td><strong>TOTAL</strong></td>
            <?php elseif (isset($pageTotals[$k])): ?>
                <td><strong><?php echo htmlspecialchars(number_format((float)$pageTotals[$k], 2)); ?></strong></td>
            <?php else: ?>
                <td></td>
            <?php endif; $i++; ?>
        <?php endforeach; ?>
    </tr>
<?php endif; ?>
</tbody></table></section>
<?php
$content = ob_get_clean();
$pageTitle = 'Reports';
$activePage = 'reports';
require __DIR__ . '/../includes/admin_layout.php';
?>
