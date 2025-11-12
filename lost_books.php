<?php
include "db.php";
include "user_sidebar.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Lost Books</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body { 
    background: #f8f9fa; 
    font-family: 'Poppins', sans-serif; 
  }
    .content-wrapper {
      margin-left: 250px;
      padding: 20px;
    }
    .table-container {
      background: #fff;
      border-radius: 15px;
      box-shadow: 0 4px 10px rgba(0,0,0,0.1);
      padding: 20px;
    }
    .table thead th {
      background-color: #212529;
      color: #fff;
    }
    .search-bar {
      max-width: 350px;
      margin-bottom: 15px;
      margin-left: auto;
    }
  </style>
</head>
<body>

<div class="content-wrapper">
  <h2 class="mb-4 text-center fw-bold"> Lost Books Record</h2>

  <!-- 🔍 Search -->
  <div class="search-bar">
    <input type="text" id="searchInput" class="form-control" placeholder="Search by borrower, title, or course...">
  </div>

  <div class="table-container">
    <table id="lostTable" class="table table-bordered table-hover text-center align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Book Title</th>
          <th>Author</th>
          <th>Borrower ID</th>
          <th>Borrower Name</th>
          <th>Course</th>
          <th>Copies Lost</th>
          <th>Date Reported</th>
          <th>Remarks</th>
        </tr>
      </thead>
      <tbody>
        <?php
        // Pagination setup
        $records_per_page = 10;
        $current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $offset = ($current_page - 1) * $records_per_page;

        // Get total records
        $total_records_query = $conn->query("SELECT COUNT(*) AS total FROM lost_books");
        $total_records = $total_records_query->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $records_per_page);

        // Get paginated records
        $sql = "SELECT lb.*, b.title, b.author 
                FROM lost_books lb
                JOIN books b ON lb.book_id = b.id
                ORDER BY lb.date_reported DESC
                LIMIT $records_per_page OFFSET $offset";
        $result = $conn->query($sql);
        $count = $offset + 1;

        if ($result && $result->num_rows > 0) {
          while ($row = $result->fetch_assoc()) {
            echo "
            <tr>
              <td>{$count}</td>
              <td>{$row['title']}</td>
              <td>{$row['author']}</td>
              <td>{$row['borrower_id']}</td>
              <td>{$row['borrower_name']}</td>
              <td>{$row['borrower_course']}</td>
              <td><span class='badge bg-danger'>{$row['copies_lost']}</span></td>
              <td>{$row['date_reported']}</td>
              <td>
                <button class='btn btn-sm btn-dark viewRemarksBtn' data-remarks=\"{$row['remarks']}\">
                  View
                </button>
              </td>
            </tr>
            ";
            $count++;
          }
        } else {
          echo "<tr><td colspan='9' class='text-center'>No lost book records found.</td></tr>";
        }
        ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <nav aria-label="Lost books pagination" class="mt-3">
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

<!-- 🗒️ Modal for Remarks -->
<div class="modal fade" id="remarksModal" tabindex="-1" aria-labelledby="remarksModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title">Lost Book Remarks</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="remarksContent">
        <!-- Remarks will appear here -->
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // 🔍 Live search (only searches visible paginated results)
  document.getElementById("searchInput").addEventListener("keyup", function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll("#lostTable tbody tr");
    rows.forEach(row => {
      const text = row.textContent.toLowerCase();
      row.style.display = text.includes(filter) ? "" : "none";
    });
  });

  // 🗒️ View Remarks Modal
  document.querySelectorAll(".viewRemarksBtn").forEach(btn => {
    btn.addEventListener("click", function() {
      const remarks = this.getAttribute("data-remarks") || "No remarks provided.";
      document.getElementById("remarksContent").innerHTML = `<p>${remarks}</p>`;
      new bootstrap.Modal(document.getElementById("remarksModal")).show();
    });
  });
</script>
</body>
</html>
