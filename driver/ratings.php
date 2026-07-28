<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Driver Ratings (driver/ratings.php)
 * ============================================================================
 * 
 * Premium Google Play-style ratings page for drivers.
 * Shows overall rating summary, rating breakdown, and customer reviews.
 * ============================================================================
 */
require_once __DIR__ . '/../includes/admin_bootstrap.php';

// Ensure we are a driver
if (!admin_is_driver()) {
    header('Location: /biyo-system/admin');
    exit();
}

$employeeId = admin_current_employee_id($pdo);
if (!$employeeId) {
    admin_set_flash('error', 'Employee record not found.');
    header('Location: /biyo-system/driver');
    exit();
}

// Fetch rating and stats
$stmt = $pdo->prepare("
    SELECT 
        d.rating, d.rating_note,
        (SELECT COUNT(*) FROM orders o WHERE o.assigned_driver_employee_id = d.employee_id) as total_assigned,
        (SELECT COUNT(*) FROM orders o WHERE o.assigned_driver_employee_id = d.employee_id AND o.order_status = 'Completed') as total_deliveries,
        (SELECT COUNT(DISTINCT osl.order_id) FROM order_status_logs osl JOIN employees ce ON ce.user_id = osl.updated_by_user_id WHERE ce.employee_id = d.employee_id AND osl.status = 'Cancelled') as cancelled_orders,
        (SELECT COUNT(*) FROM driver_expenses de WHERE de.employee_id = d.employee_id AND de.status = 'Approved') as approved_expenses
    FROM driver_details d
    WHERE d.employee_id = ?
");
$stmt->execute([$employeeId]);
$driverStats = $stmt->fetch();

// Fetch customer reviews
$reviewsStmt = $pdo->prepare("
    SELECT dr.rating, dr.comment, dr.created_at, 
           c.full_name AS customer_name, o.order_no
    FROM driver_ratings dr
    JOIN customers c ON c.customer_id = dr.customer_id
    JOIN orders o ON o.order_id = dr.order_id
    WHERE dr.driver_id = ?
    ORDER BY dr.created_at DESC
    LIMIT 20
");
$reviewsStmt->execute([$employeeId]);
$customerReviews = $reviewsStmt->fetchAll();

// Calculate rating breakdown (how many 5-star, 4-star, etc.)
$breakdownStmt = $pdo->prepare("
    SELECT rating, COUNT(*) as cnt 
    FROM driver_ratings 
    WHERE driver_id = ? 
    GROUP BY rating 
    ORDER BY rating DESC
");
$breakdownStmt->execute([$employeeId]);
$breakdownRows = $breakdownStmt->fetchAll();
$totalReviews = 0;
$ratingBreakdown = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach ($breakdownRows as $br) {
    $ratingBreakdown[(int)$br['rating']] = (int)$br['cnt'];
    $totalReviews += (int)$br['cnt'];
}

// Calculate average from customer reviews
$avgRating = $totalReviews > 0 
    ? array_sum(array_map(fn($k, $v) => $k * $v, array_keys($ratingBreakdown), array_values($ratingBreakdown))) / $totalReviews
    : 0.0;

$adminRating = (float)($driverStats['rating'] ?? 0);
$stars = round($avgRating);

ob_start();
?>
<section class="summary-grid">
    <article class="summary-card">
        <span class="summary-icon c1"><i class="fi fi-rr-star"></i></span>
        <div class="summary-meta"><strong><?php echo number_format($avgRating, 1); ?> / 5.0</strong><span>My Rating</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c2"><i class="fi fi-rr-truck-side"></i></span>
        <div class="summary-meta"><strong><?php echo (int)($driverStats['total_deliveries'] ?? 0); ?></strong><span>Total Deliveries</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c3"><i class="fi fi-rr-cross-circle"></i></span>
        <div class="summary-meta"><strong><?php echo (int)($driverStats['cancelled_orders'] ?? 0); ?></strong><span>Cancelled Orders</span></div>
    </article>
    <article class="summary-card">
        <span class="summary-icon c4"><i class="fi fi-rr-check-circle"></i></span>
        <div class="summary-meta"><strong><?php echo (int)($driverStats['approved_expenses'] ?? 0); ?></strong><span>Approved Expenses</span></div>
    </article>
</section>

<!-- â•â•â• RATING OVERVIEW (Google Play Style) â•â•â• -->
<section class="card rating-overview-card driver-rating-overview-card">
    <h3>Ratings & Reviews</h3>
    <div class="rating-overview">
        <!-- Left: Big number + stars -->
        <div class="rating-overview-left">
            <div class="rating-big-number"><?php echo number_format($avgRating, 1); ?></div>
            <div class="rating-stars-row">
                <?php for($i = 1; $i <= 5; $i++): ?>
                    <?php if ($i <= floor($avgRating)): ?>
                        <span class="rating-star-filled">&#9733;</span>
                    <?php elseif ($i - $avgRating < 1 && $i - $avgRating > 0): ?>
                        <span class="rating-star-half">&#9733;</span>
                    <?php else: ?>
                        <span class="rating-star-empty">&#9733;</span>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
            <div class="rating-total-count"><?php echo $totalReviews; ?> review<?php echo $totalReviews !== 1 ? 's' : ''; ?></div>
        </div>
        <!-- Right: Breakdown bars -->
        <div class="rating-overview-right">
            <?php for($s = 5; $s >= 1; $s--): ?>
                <?php 
                // Progress bar increases by 5% per review, capped at 100%
                $pct = min(100, $ratingBreakdown[$s] * 5); 
                ?>
                <div class="rating-bar-row">
                    <span class="rating-bar-label"><?php echo $s; ?></span>
                    <div class="rating-bar-track">
                        <div class="rating-bar-fill" style="width: <?php echo $pct; ?>%"></div>
                    </div>
                    <span class="rating-bar-count"><?php echo $ratingBreakdown[$s]; ?></span>
                </div>
            <?php endfor; ?>
        </div>
    </div>
</section>

<!-- â•â•â• CUSTOMER REVIEWS (Google Play Style) â•â•â• -->
<section class="card driver-customer-reviews-card">
    <h3>Customer Reviews</h3>
    <?php if (empty($customerReviews)): ?>
        <div class="empty-reviews">
            <i class="fi fi-rr-comment-alt" style="font-size: 2.5rem; color: var(--muted); display: block; margin-bottom: 0.75rem;"></i>
            <p style="color: var(--muted); font-size: 0.95rem;">Wali macaamiil kaa ma aysan qorin review.<br>Marka orders la dhamaystiro, macaamiisha ayaa kuu qori kara.</p>
        </div>
    <?php else: ?>
        <div class="reviews-list">
            <?php foreach ($customerReviews as $review): ?>
                <div class="review-item">
                    <!-- Row 1: Avatar and Name -->
                    <div class="review-user-row">
                        <div class="review-avatar">
                            <?php echo strtoupper(mb_substr($review['customer_name'], 0, 1)); ?>
                        </div>
                        <span class="review-name"><?php echo htmlspecialchars($review['customer_name']); ?></span>
                        <div class="review-order-badge"><?php echo htmlspecialchars($review['order_no']); ?></div>
                    </div>
                    
                    <!-- Row 2: Stars and Date -->
                    <div class="review-stars-date-row">
                        <div class="review-stars">
                            <?php for($i = 1; $i <= 5; $i++): ?>
                                <span class="<?php echo $i <= (int)$review['rating'] ? 'rating-star-filled' : 'rating-star-empty'; ?>">&#9733;</span>
                            <?php endfor; ?>
                        </div>
                        <span class="review-date"><?php echo date('F j, Y', strtotime($review['created_at'])); ?></span>
                    </div>
                    
                    <!-- Row 3: Comment -->
                    <?php if (!empty($review['comment'])): ?>
                        <p class="review-comment"><?php echo nl2br(htmlspecialchars($review['comment'])); ?></p>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<style>
/* â•â•â• RATING OVERVIEW â•â•â• */
.rating-overview-card { overflow: visible; }
.driver-rating-overview-card {
    margin-bottom: 1.5rem;
}
.driver-customer-reviews-card {
    padding-top: 1.25rem;
}
.driver-customer-reviews-card h3 {
    margin-bottom: 1.25rem;
}
.rating-overview {
    display: flex;
    align-items: center;
    gap: 2.5rem;
    padding: 1.25rem 0 0.5rem;
}
.rating-overview-left {
    text-align: center;
    min-width: 120px;
    flex-shrink: 0;
}
.rating-big-number {
    font-size: 3.2rem;
    font-weight: 800;
    line-height: 1;
    color: var(--text);
    letter-spacing: -1px;
}
.rating-stars-row {
    margin: 0.5rem 0 0.35rem;
    display: flex;
    justify-content: center;
    gap: 2px;
    font-size: 1rem;
}
/* Google Play Green Color theme */
.rating-star-filled { color: #0f9d58; }
.rating-star-half { color: #81c784; }
.rating-star-empty { color: #e0e0e0; }
.rating-total-count {
    font-size: 0.82rem;
    color: var(--muted);
    margin-top: 0.15rem;
}
.rating-overview-right {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.rating-bar-row {
    display: flex;
    align-items: center;
    gap: 8px;
}
.rating-bar-label {
    font-size: 0.82rem;
    font-weight: 600;
    color: var(--muted);
    width: 14px;
    text-align: right;
    flex-shrink: 0;
}
.rating-bar-track {
    flex: 1;
    height: 10px;
    background: var(--line);
    border-radius: 5px;
    overflow: hidden;
}
.rating-bar-fill {
    height: 100%;
    border-radius: 5px;
    background: #0f9d58;
    transition: width 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}
.rating-bar-count {
    font-size: 0.78rem;
    color: var(--muted);
    width: 22px;
    text-align: left;
    flex-shrink: 0;
}

/* â•â•â• CUSTOMER REVIEWS â•â•â• */
.empty-reviews {
    text-align: center;
    padding: 2.5rem 1rem;
}
.reviews-list {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    padding-top: 0.5rem;
}
.review-item {
    padding-bottom: 1.5rem;
    border-bottom: 1px solid var(--line);
}
.review-item:last-child { 
    border-bottom: none;
    padding-bottom: 0;
}
.review-user-row {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 0.5rem;
}
.review-avatar {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #0097a7; /* Teal color like Google Play */
    color: #fff;
    font-weight: 600;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    text-transform: uppercase;
}
.review-name {
    font-weight: 500;
    font-size: 0.95rem;
    color: var(--text);
}
.review-order-badge {
    margin-left: auto;
    font-size: 0.72rem;
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--panel);
    border: 1px solid var(--line);
    color: var(--muted);
    font-weight: 500;
}
.review-stars-date-row {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 0.6rem;
    margin-left: 44px;
}
.review-stars {
    display: flex;
    gap: 2px;
    font-size: 1.05rem;
    line-height: 1;
}
.review-date {
    font-size: 0.78rem;
    color: var(--muted);
}
.review-comment {
    margin: 0 0 0 44px;
    font-size: 0.9rem;
    line-height: 1.6;
    color: var(--text);
}

/* â•â•â• RESPONSIVE â•â•â• */
@media (max-width: 600px) {
    .rating-overview {
        flex-direction: column;
        gap: 1.25rem;
    }
    .rating-overview-left { min-width: auto; }
    .review-order-badge { display: none; }
}
</style>

<?php
$content = ob_get_clean();
$pageTitle = 'My Ratings';
$activePage = 'ratings';
require __DIR__ . '/../includes/admin_layout.php';
?>

