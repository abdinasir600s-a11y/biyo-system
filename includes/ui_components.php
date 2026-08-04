<?php
/**
 * ============================================================================
 * BIYO SYSTEM - UI Components (includes/ui_components.php)
 * ============================================================================
 * 
 * Centralized UI components and helpers.
 * ============================================================================
 */

function ui_input($name, $label, $type = 'text', $value = '', $placeholder = '', $required = true, $class = '', $attrs = []) {
    $attrStr = '';
    foreach ($attrs as $k => $v) { $attrStr .= " $k=\"" . htmlspecialchars($v) . "\""; }
    $requiredAttr = $required ? 'required' : '';
    
    $inputHtml = "<input type=\"$type\" id=\"$name\" name=\"$name\" value=\"" . htmlspecialchars($value) . "\" placeholder=\"" . htmlspecialchars($placeholder) . "\" class=\"ui-input $class\" $attrStr $requiredAttr>";
    
    if ($type === 'password') {
        $inputHtml = "
        <div class=\"password-wrapper\">
            $inputHtml
            <button type=\"button\" class=\"password-toggle\" onclick=\"togglePassword(this)\" title=\"Toggle Password\">
                <i class=\"fi fi-rr-eye\"></i>
            </button>
        </div>";
    }
    
    return "
    <div class=\"ui-field\">
        <label for=\"$name\">$label</label>
        $inputHtml
    </div>";
}

function ui_select($name, $label, $options, $selected = '', $required = true, $class = '', $attrs = []) {
    $attrStr = '';
    foreach ($attrs as $k => $v) { $attrStr .= " $k=\"" . htmlspecialchars($v) . "\""; }
    $requiredAttr = $required ? 'required' : '';
    $optionsHtml = '';
    foreach ($options as $val => $txt) {
        $sel = (string)$val === (string)$selected ? 'selected' : '';
        $optionsHtml .= "<option value=\"" . htmlspecialchars($val) . "\" $sel>" . htmlspecialchars($txt) . "</option>";
    }
    return "
    <div class=\"ui-field\">
        <label for=\"$name\">$label</label>
        <select id=\"$name\" name=\"$name\" class=\"ui-input $class\" $attrStr $requiredAttr>
            $optionsHtml
        </select>
    </div>";
}

function ui_textarea($name, $label, $value = '', $placeholder = '', $required = true, $class = '', $attrs = []) {
    $attrStr = '';
    foreach ($attrs as $k => $v) { $attrStr .= " $k=\"" . htmlspecialchars($v) . "\""; }
    $requiredAttr = $required ? 'required' : '';
    return "
    <div class=\"ui-field\">
        <label for=\"$name\">$label</label>
        <textarea id=\"$name\" name=\"$name\" placeholder=\"" . htmlspecialchars($placeholder) . "\" class=\"ui-input $class\" $attrStr $requiredAttr>" . htmlspecialchars($value) . "</textarea>
    </div>";
}

function ui_summary_cards($cards) {
    $html = '<div class="summary-grid">';
    foreach ($cards as $c) {
        $colorClass = $c['color'] ?? 'c1';
        $val = (float)str_replace(',', '', (string)$c['value']);
        $displayValue = $c['display_value'] ?? number_format($val);
        $html .= "
        <div class=\"summary-card\">
            <div class=\"summary-icon $colorClass\"><i class=\"{$c['icon']}\"></i></div>
            <div class=\"summary-meta\">
                <strong>" . htmlspecialchars((string)$displayValue) . "</strong>
                <span>{$c['label']}</span>
            </div>
        </div>";
    }
    $html .= '</div>';
    return $html;
}

function ui_paginate($totalItems, $perPage = 20) {
    $totalPages = max(1, ceil($totalItems / $perPage));
    $page = isset($_GET['page']) ? (int)$_GET['page'] : $totalPages;
    if ($page < 1) {
        $page = 1;
    }
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    return [
        'total' => $totalItems,
        'per_page' => $perPage,
        'page' => $page,
        'total_pages' => $totalPages,
        'offset' => ($page - 1) * $perPage
    ];
}

function ui_action_icons($deleteUrl = '', $editUrl = '', $viewUrl = '') {
    $html = '<div class="action-icons">';
    if ($viewUrl) $html .= "<a href=\"$viewUrl\" class=\"action-btn view\" title=\"View\"><i class=\"fi fi-rr-eye\"></i></a>";
    if ($editUrl) $html .= "<a href=\"$editUrl\" class=\"action-btn edit\" title=\"Edit\"><i class=\"fi fi-rr-edit\"></i></a>";
    if ($deleteUrl) $html .= "<a href=\"$deleteUrl\" class=\"action-btn delete\" title=\"Delete\"><i class=\"fi fi-rr-trash\"></i></a>";
    $html .= '</div>';
    return $html;
}

function ui_clean_address($region, $district, $street) {
    $parts = [];
    $region = trim((string)$region);
    $district = trim((string)$district);
    $street = trim((string)$street);
    
    if ($region !== '' && $region !== '-') $parts[] = $region;
    if ($district !== '' && $district !== '-') $parts[] = $district;
    if ($street !== '' && $street !== '-') $parts[] = $street;
    
    return implode(' / ', $parts) ?: '-';
}

function ui_pagination_links($page, $totalPages) {
    if ($totalPages <= 1) return '';
    $params = $_GET;
    $html = '<div class="pagination">';
    for ($i = 1; $i <= $totalPages; $i++) {
        $params['page'] = $i;
        $url = '?' . http_build_query($params);
        $active = $i === (int)$page ? 'active' : '';
        $html .= '<a class="page-link ' . $active . '" href="' . htmlspecialchars($url) . '">' . $i . '</a>';
    }
    $html .= '</div>';
    return $html;
}

function ui_button($label, $nameOrType = 'submit', $class = '', $attrs = []) {
    $type = in_array($nameOrType, ['submit', 'button', 'reset']) ? $nameOrType : 'submit';
    $name = ($type === 'submit' && $nameOrType !== 'submit') ? $nameOrType : '';
    $attrStr = $name ? " name=\"" . htmlspecialchars($name) . "\"" : "";
    foreach ($attrs as $k => $v) { $attrStr .= " $k=\"" . htmlspecialchars($v) . "\""; }
    return "<button type=\"$type\" class=\"ui-btn $class\" $attrStr>$label</button>";
}

function ui_status_badge($status) {
    $map = [
        'Pending' => 'pending',
        'Reviewed' => 'info',
        'SourceRecorded' => 'indigo',
        'Assigned' => 'warning',
        'Accepted' => 'cyan',
        'On Delivery' => 'teal',
        'Completed' => 'success',
        'Delivered' => 'success',
        'Cancelled' => 'danger',
        'Rejected' => 'danger',
        'Active' => 'success',
        'Inactive' => 'muted',
        'Maintenance' => 'warning',
        'Busy' => 'warning',
        'Paid' => 'success',
        'Unpaid' => 'danger',
        'Partial' => 'warning'
    ];
    $class = $map[$status] ?? strtolower(str_replace(' ', '-', $status));
    $label = htmlspecialchars($status);
    if ($status === 'Completed') $label = 'Delivered';
    if ($status === 'Reviewed') $label = 'In Progress';
    return "<span class=\"status-badge $class\">$label</span>";
}

function ui_toast($message, $type = 'success') {
    return "
    <div class=\"ui-toast $type\">
        <div class=\"toast-content\">$message</div>
        <button class=\"toast-close\">&times;</button>
    </div>";
}

function ui_location_map($districtsByRegion = [], $vehiclesByTankerType = []) {
    $dJson = json_encode($districtsByRegion ?: [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $vJson = json_encode($vehiclesByTankerType ?: [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    echo "\n<!-- Location Data Maps -->\n";
    echo "<script type=\"application/json\" id=\"districtsMap\">$dJson</script>\n";
    echo "<script type=\"application/json\" id=\"tankerVehicleMap\">$vJson</script>\n";
}
?>
