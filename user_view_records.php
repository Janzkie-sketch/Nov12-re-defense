<?php
session_start();
include "db.php";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <title>Borrow Records</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
     body { 
    background: #f8f9fa; 
    font-family: 'Poppins', sans-serif; 
    }
    .content-wrapper {
      margin-left: 250px;
      padding: 20px;
    }
    h2 {
      font-weight: 700;
      color: #000;
    }
    .table-container {
      background: #fff;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 4px 10px rgba(0,0,0,0.1);
      padding: 10px;
    }
    .table thead th {
      background-color: #212529;
      color: #fff;
    }
    .search-container {
      display: flex;
      justify-content: flex-end;
      margin-bottom: 15px;
    }
    .search-container input {
      width: 300px;
      border-radius: 5px;
      border: 1px solid #ccc;
      padding: 8px 12px;
    }
  </style>
</head>
<body>

<?php include "user_sidebar.php"; ?>

<div class="content-wrapper">
  <h2 class="mb-4 text-center">Borrow Records</h2>

  <!-- 🔍 Search Bar -->
  <div class="search-container">
    <input type="text" id="searchInput" placeholder="Search by name, title, or course...">
  </div>

  <div class="container table-container">
    <table id="recordsTable" class="table table-bordered table-striped text-center align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Book Title</th>
          <th>Author</th>
          <th>Borrower ID</th> <!-- ✅ Added Borrower ID -->
          <th>Borrower Name</th>
          <th>Course</th>
          <th>Borrow Processed By</th>
          <th>Date Borrowed</th>
          <th>Expected Return</th>
          <th>Actual Return</th>
          <th>Return Processed By</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php
        // Pagination setup
        $records_per_page = 10;
        $current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $offset = ($current_page - 1) * $records_per_page;

        // Get total records
        $total_records_query = $conn->query("SELECT COUNT(*) AS total FROM borrow_records");
        $total_records = $total_records_query->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $records_per_page);

        // Get paginated records
        $sql = "SELECT br.*, b.title, b.author 
                FROM borrow_records br
                JOIN books b ON br.book_id = b.id
                ORDER BY br.date_borrowed DESC
                LIMIT $records_per_page OFFSET $offset";
        $result = $conn->query($sql);
        $counter = $offset + 1;

        if ($result && $result->num_rows > 0) {
          while ($row = $result->fetch_assoc()) {
              $status = $row['actual_return_date'] 
                        ? "<span class='badge bg-success'>Returned</span>" 
                        : "<span class='badge bg-danger'>Not Returned</span>";

              echo "
              <tr>
                <td>{$counter}</td>
                <td>{$row['title']}</td>
                <td>{$row['author']}</td>
                <td>{$row['borrower_id']}</td> <!-- ✅ Display Borrower ID -->
                <td>{$row['borrower_name']}</td>
                <td>{$row['borrower_course']}</td>
                <td>" . (!empty($row['borrow_processed_by']) ? htmlspecialchars($row['borrow_processed_by']) : "<span class='text-muted'>—</span>") . "</td>
                <td>{$row['date_borrowed']}</td>
                <td>{$row['expected_return_date']}</td>
                <td>" . ($row['actual_return_date'] ?: "<span class='text-danger'>—</span>") . "</td>
                <td>" . (!empty($row['return_processed_by']) ? htmlspecialchars($row['return_processed_by']) : "<span class='text-muted'>—</span>") . "</td>
                <td>$status</td>
              </tr>";
              $counter++;
          }
        } else {
          echo "<tr><td colspan='10' class='text-center'>No borrow records found.</td></tr>";
        }
        ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <nav aria-label="Records pagination" class="mt-3">
    <ul class="pagination justify-content-center">
      <li class="page-item <?= $current_page == 1 ? 'disabled' : '' ?>">
        <a class="page-link" href="?page=<?= $current_page - 1 ?>">Previous</a>
      </li>
      <?php
      $start_page = max(1, $current_page - 2);
      $end_page = min($total_pages, $current_page + 2);
      
      if ($start_page > 1) {
        echo "<li class='page-item'><a class='page-link' href='?page=1'>1</a></li>";
        if ($start_page > 2) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
      }
      
      for ($i = $start_page; $i <= $end_page; $i++) {
        $active = $i == $current_page ? 'active' : '';
        echo "<li class='page-item $active'><a class='page-link' href='?page=$i'>$i</a></li>";
      }
      
      if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
        echo "<li class='page-item'><a class='page-link' href='?page=$total_pages'>$total_pages</a></li>";
      }
      ?>
      <li class="page-item <?= $current_page == $total_pages ? 'disabled' : '' ?>">
        <a class="page-link" href="?page=<?= $current_page + 1 ?>">Next</a>
      </li>
    </ul>
    <div class="text-center mt-2 text-muted small">
      Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> records
    </div>
  </nav>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>
  // 🔍 Search functionality
  document.getElementById('searchInput').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll('#recordsTable tbody tr');
    rows.forEach(row => {
      const text = row.textContent.toLowerCase();
      row.style.display = text.includes(filter) ? '' : 'none';
    });
  });
</script>

</body>
</html>
