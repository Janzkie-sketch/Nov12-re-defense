<?php
session_start();
include "db.php";

// ✅ Get total books
$total_books_query = $conn->query("SELECT COUNT(*) AS total FROM books");
$total_books = $total_books_query ? $total_books_query->fetch_assoc()['total'] : 0;

// ✅ Get issued books
$issued_books_query = $conn->query("SELECT COUNT(*) AS total FROM borrow_records");
$issued_books = $issued_books_query ? $issued_books_query->fetch_assoc()['total'] : 0;

// ✅ Get total users
$total_users_query = $conn->query("SELECT COUNT(*) AS total FROM users");
$total_users = $total_users_query ? $total_users_query->fetch_assoc()['total'] : 0;

// ✅ Compute available books
$available_books_query = $conn->query("SELECT SUM(available_copies) AS available FROM books");
$available_books = $available_books_query ? $available_books_query->fetch_assoc()['available'] : 0;

// ✅ Get overdue books (not returned past expected date)
$today = date("Y-m-d");
$overdue_books = $conn->query("
  SELECT br.*, b.title, b.author,
         DATEDIFF('$today', br.expected_return_date) AS days_overdue
  FROM borrow_records br
  JOIN books b ON b.id = br.book_id
  WHERE br.actual_return_date IS NULL 
    AND br.expected_return_date < '$today'
  ORDER BY br.expected_return_date ASC
");

$overdue_count = $overdue_books->num_rows;
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Admin Dashboard</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <style>
    body {
      background: linear-gradient(135deg, #fff5f7, #ffe4e6);
      font-family: 'Poppins', sans-serif;
      color: #333;
    }

    .content {
      padding: 2rem;
      margin-left: 220px;
    }

    .stat-card {
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
      border-radius: 15px;
      transition: all 0.3s ease;
      cursor: pointer;
      text-decoration: none;
      color: inherit;
      display: block;
    }

    .stat-card:hover {
      transform: translateY(-8px);
      box-shadow: 0 8px 25px rgba(0, 0, 0, 0.25);
    }

    .stat-card .card {
      border: none;
      background: white;
    }

    .stat-number {
      font-size: 2.5rem;
      font-weight: 700;
    }

    .stat-label {
      color: #6c757d;
      font-size: 1rem;
    }


    .overdue-notification {
      background: linear-gradient(135deg, #ff6b6b, #ee5a6f);
      border-radius: 15px;
      padding: 1.5rem;
      box-shadow: 0 4px 15px rgba(255, 107, 107, 0.3);
      margin-bottom: 2rem;
      color: white;
    }

    .overdue-notification h5 {
      color: white;
      margin-bottom: 1rem;
    }

    .overdue-item {
      background: rgba(255, 255, 255, 0.2);
      padding: 0.75rem;
      border-radius: 8px;
      margin-bottom: 0.5rem;
      backdrop-filter: blur(10px);
    }

    .overdue-item:last-child {
      margin-bottom: 0;
    }

    .days-badge {
      background: rgba(255, 255, 255, 0.3);
      padding: 0.25rem 0.75rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: bold;
      margin-left: 10px;
    }

    .overdue-table-section {
      background: white;
      border-radius: 15px;
      padding: 1.5rem;
      box-shadow: 0 4px 10px rgba(0,0,0,0.1);
      margin-top: 2rem;
    }

    .overdue-table-section h5 {
      color: #dc3545;
      margin-bottom: 1rem;
      font-weight: bold;
    }

    .overdue-table {
      width: 100%;
    }

    .overdue-table thead th {
      background-color: #dc3545;
      color: white;
      padding: 12px;
      text-align: center;
    }

    .overdue-table tbody td {
      padding: 10px;
      text-align: center;
      vertical-align: middle;
    }

    .overdue-table tbody tr {
      background-color: #fff;
    }

    .overdue-table tbody tr:hover {
      background-color: #ffe6e6;
    }

    .overdue-row {
      background-color: #ffe6e6 !important;
    }

    .pagination .page-link {
      color: #6a11cb;
    }
    .pagination .page-item.active .page-link {
      background-color: #6a11cb;
      border-color: #6a11cb;
    }
    .pagination .page-link:hover {
      color: #4e0dbd;
    }

    footer {
      margin-top: 3rem;
      color: #888;
      text-align: center;
    }
  </style>
</head>
<body>

  <?php include "sidebar.php"; ?>

  <div class="content">
    <h2 class="mb-5 text-center"> Dashboard Overview</h2>

    <!-- ⚠️ OVERDUE BOOKS NOTIFICATION -->
    <?php if ($overdue_count > 0): ?>
    <div class="overdue-notification">
      <h5>
        <i class="bi bi-exclamation-triangle-fill"></i> 
        Overdue Books Alert (<?= $overdue_count ?>)
      </h5>
      <div class="overflow-auto" style="max-height: 300px;">
        <?php 
        $overdue_books->data_seek(0); // Reset pointer
        while ($overdue = $overdue_books->fetch_assoc()): 
          $days = $overdue['days_overdue'];
        ?>
          <div class="overdue-item">
            <strong><?= htmlspecialchars($overdue['title']) ?></strong> 
            by <?= htmlspecialchars($overdue['author']) ?><br>
            <small>
              Borrower: <strong><?= htmlspecialchars($overdue['borrower_name']) ?></strong> 
              (<?= htmlspecialchars($overdue['borrower_id']) ?>) | 
              Expected: <?= $overdue['expected_return_date'] ?>
              <span class="days-badge">
                <?= $days ?> day<?= $days > 1 ? 's' : '' ?> overdue
              </span>
            </small>
          </div>
        <?php endwhile; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="row text-center g-4">
      <div class="col-md-4 col-12">
        <a href="manage_books.php" class="stat-card">
          <div class="card p-4 h-100">
            <i class="bi bi-book-fill display-5 text-primary mb-2"></i>
            <h4 class="stat-number"><?= $total_books ?></h4>
            <p class="stat-label">All Books</p>
          </div>
        </a>
      </div>
      <div class="col-md-4 col-12">
        <a href="view_records.php" class="stat-card">
          <div class="card p-4 h-100">
            <i class="bi bi-journal-check display-5 text-success mb-2"></i>
            <h4 class="stat-number"><?= $issued_books ?></h4>
            <p class="stat-label">Borrowed Books</p>
          </div>
        </a>
      </div>
      <div class="col-md-4 col-12">
        <a href="manage_users.php" class="stat-card">
          <div class="card p-4 h-100">
            <i class="bi bi-people-fill display-5 text-danger mb-2"></i>
            <h4 class="stat-number"><?= $total_users ?></h4>
            <p class="stat-label">Users</p>
          </div>
        </a>
      </div>
      <?php if ($overdue_count > 0): ?>
      <div class="col-md-4 col-12">
        <div class="card stat-card p-4" style="border: 2px solid #ff6b6b;">
          <i class="bi bi-exclamation-triangle-fill display-5 text-danger mb-2"></i>
          <h4 class="stat-number text-danger"><?= $overdue_count ?></h4>
          <p class="stat-label">Overdue Books</p>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <!-- ⚠️ OVERDUE BOOKS TABLE -->
    <?php if ($overdue_count > 0): ?>
    <div class="overdue-table-section">
      <h5>
        <i class="bi bi-exclamation-triangle-fill"></i> 
        Overdue Books List (<?= $overdue_count ?>)
      </h5>
      <div class="table-responsive">
        <table class="table table-bordered table-striped overdue-table">
          <thead>
            <tr>
              <th>#</th>
              <th>Book Title</th>
              <th>Author</th>
              <th>Borrower ID</th>
              <th>Borrower Name</th>
              <th>Course</th>
              <th>Date Borrowed</th>
              <th>Expected Return</th>
              <th>Days Overdue</th>
              <th>Copies</th>
            </tr>
          </thead>
          <tbody>
            <?php 
            // ✅ Pagination for overdue books
            $overdue_records_per_page = 10;
            $overdue_current_page = isset($_GET['overdue_page']) ? (int)$_GET['overdue_page'] : 1;
            $overdue_offset = ($overdue_current_page - 1) * $overdue_records_per_page;
            $overdue_total_pages = ceil($overdue_count / $overdue_records_per_page);

            // Reset and get paginated results
            $overdue_books->data_seek(0);
            $overdue_all = $overdue_books->fetch_all(MYSQLI_ASSOC);
            $overdue_paginated = array_slice($overdue_all, $overdue_offset, $overdue_records_per_page);
            $counter = $overdue_offset + 1;

            if (count($overdue_paginated) > 0) {
              foreach ($overdue_paginated as $overdue): 
                $days = $overdue['days_overdue'];
            ?>
              <tr class="overdue-row">
                <td><?= $counter ?></td>
                <td><strong><?= htmlspecialchars($overdue['title']) ?></strong></td>
                <td><?= htmlspecialchars($overdue['author']) ?></td>
                <td><?= htmlspecialchars($overdue['borrower_id']) ?></td>
                <td><?= htmlspecialchars($overdue['borrower_name']) ?></td>
                <td><?= htmlspecialchars($overdue['borrower_course']) ?></td>
                <td><?= $overdue['date_borrowed'] ?></td>
                <td>
                  <?= $overdue['expected_return_date'] ?>
                  <span class="badge bg-danger ms-2">
                    <?= $days ?> day<?= $days > 1 ? 's' : '' ?>
                  </span>
                </td>
                <td>
                  <span class="badge bg-danger" style="font-size: 0.9rem;">
                    <?= $days ?> day<?= $days > 1 ? 's' : '' ?> overdue
                  </span>
                </td>
                <td><?= $overdue['copies_borrowed'] ?></td>
              </tr>
            <?php 
              $counter++;
              endforeach;
            } else {
              echo "<tr><td colspan='10' class='text-center'>No overdue books found.</td></tr>";
            }
            ?>
          </tbody>
        </table>
      </div>

      <!-- ✅ Pagination for Overdue Books -->
      <?php if ($overdue_total_pages > 1): ?>
      <nav aria-label="Overdue books pagination" class="mt-3">
        <ul class="pagination justify-content-center pagination-sm">
          <li class="page-item <?= $overdue_current_page == 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="?overdue_page=<?= $overdue_current_page - 1 ?>">Previous</a>
          </li>
          <?php
          $start_page = max(1, $overdue_current_page - 2);
          $end_page = min($overdue_total_pages, $overdue_current_page + 2);
          
          if ($start_page > 1) {
            echo "<li class='page-item'><a class='page-link' href='?overdue_page=1'>1</a></li>";
            if ($start_page > 2) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
          }
          
          for ($i = $start_page; $i <= $end_page; $i++) {
            $active = $i == $overdue_current_page ? 'active' : '';
            echo "<li class='page-item $active'><a class='page-link' href='?overdue_page=$i'>$i</a></li>";
          }
          
          if ($end_page < $overdue_total_pages) {
            if ($end_page < $overdue_total_pages - 1) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
            echo "<li class='page-item'><a class='page-link' href='?overdue_page=$overdue_total_pages'>$overdue_total_pages</a></li>";
          }
          ?>
          <li class="page-item <?= $overdue_current_page == $overdue_total_pages ? 'disabled' : '' ?>">
            <a class="page-link" href="?overdue_page=<?= $overdue_current_page + 1 ?>">Next</a>
          </li>
        </ul>
        <div class="text-center mt-2 text-muted small">
          Showing <?= $overdue_offset + 1 ?> to <?= min($overdue_offset + $overdue_records_per_page, $overdue_count) ?> of <?= $overdue_count ?> overdue records
        </div>
      </nav>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <footer class="mt-4">Library Management System</footer>
  </div>

  <!-- JS SECTION -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
