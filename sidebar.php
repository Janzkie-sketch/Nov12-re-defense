<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include "db.php";

// ✅ Get overdue count for notification badge
$today = date("Y-m-d");
$overdue_count_query = $conn->query("
  SELECT COUNT(*) AS overdue_count
  FROM borrow_records
  WHERE actual_return_date IS NULL 
    AND expected_return_date < '$today'
");
$overdue_count = $overdue_count_query ? $overdue_count_query->fetch_assoc()['overdue_count'] : 0;
?>

<div class="sidebar">
  <h3>Admin</h3>
  <a href="admin_dashboard.php">
    <i class="bi bi-speedometer2"></i> Dashboard
    <?php if ($overdue_count > 0): ?>
      <span class="notification-badge"><?= $overdue_count ?></span>
    <?php endif; ?>
  </a>
  <a href="manage_books.php"><i class="bi bi-journal-bookmark-fill"></i> Manage Books</a>
  <a href="view_records.php"><i class="bi bi-view-list"></i> View Records</a>
  <a href="manage_users.php"><i class="bi bi-people-fill"></i> Manage Users</a>
  <a href="LB.penalty.php"><i class="bi bi-shield-exclamation"></i> Overdue Penalties</a>
  <a href="damaged_books.php"><i class="bi bi-exclamation-triangle-fill"></i> Damaged Books</a>
  <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Logout</a>


  <h6>
    Hello, 
    <?php 
    if (isset($_SESSION['username'])) {
        echo htmlspecialchars($_SESSION['username']); 
    } else {
        echo "Guest";
    }
    ?>
  </h6>
</div>

<link rel="stylesheet" href="css/sidebar.css">
