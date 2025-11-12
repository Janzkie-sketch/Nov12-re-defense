<?php
session_start();
include "db.php";

# ✅ Handle bulk delete by month/year
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_by_period'])) {
    $month = isset($_POST['delete_month']) ? (int)$_POST['delete_month'] : 0;
    $year = isset($_POST['delete_year']) ? (int)$_POST['delete_year'] : 0;

    if ($month < 1 || $month > 12 || $year < 1900) {
        $_SESSION['message'] = "Please select a valid month and year.";
        $_SESSION['message_type'] = "error";
    } else {
        $conn->begin_transaction();
        try {
            $select = $conn->prepare("SELECT id, book_id, copies_borrowed, actual_return_date FROM borrow_records WHERE MONTH(date_borrowed) = ? AND YEAR(date_borrowed) = ?");
            $select->bind_param("ii", $month, $year);
            $select->execute();
            $records = $select->get_result();

            if ($records->num_rows === 0) {
                $_SESSION['message'] = "No records found for $month/$year.";
                $_SESSION['message_type'] = "info";
                $select->close();
                $conn->rollback();
            } else {
                $updateBook = $conn->prepare("UPDATE books SET available_copies = available_copies + ? WHERE id = ?");
                $deleteStmt = $conn->prepare("DELETE FROM borrow_records WHERE id = ?");
                $deletedCount = 0;

                while ($row = $records->fetch_assoc()) {
                    if (empty($row['actual_return_date'])) {
                        $updateBook->bind_param("ii", $row['copies_borrowed'], $row['book_id']);
                        $updateBook->execute();
                    }

                    $deleteStmt->bind_param("i", $row['id']);
                    $deleteStmt->execute();
                    $deletedCount++;
                }

                $updateBook->close();
                $deleteStmt->close();
                $select->close();
                $conn->commit();

                $_SESSION['message'] = "$deletedCount record(s) deleted for ".date('F Y', mktime(0, 0, 0, $month, 1, $year)).".";
                $_SESSION['message_type'] = "success";
            }
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
            $_SESSION['message_type'] = "error";
        }
    }

    header("Location: view_records.php");
    exit();
}

# ✅ Handle delete request here (before HTML output)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_id'])) {
    $record_id = intval($_POST['record_id']);

    // Check if record exists
    $check = $conn->prepare("SELECT * FROM borrow_records WHERE id = ?");
    $check->bind_param("i", $record_id);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows === 0) {
        $_SESSION['message'] = "Record not found!";
        $_SESSION['message_type'] = "error";
        header("Location: view_records.php");
        exit();
    }

    $record = $result->fetch_assoc();
    $check->close();

    // Optional: ibalik ang available_copies kung wala pa na-return
    if (empty($record['actual_return_date'])) {
        $book_id = $record['book_id'];
        $copies = $record['copies_borrowed'];

        $updateBook = $conn->prepare("UPDATE books SET available_copies = available_copies + ? WHERE id = ?");
        $updateBook->bind_param("ii", $copies, $book_id);
        $updateBook->execute();
        $updateBook->close();
    }

    // Delete the record
    $delete = $conn->prepare("DELETE FROM borrow_records WHERE id = ?");
    $delete->bind_param("i", $record_id);

    if ($delete->execute()) {
        $_SESSION['message'] = "Record deleted successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error deleting record.";
        $_SESSION['message_type'] = "error";
    }

    $delete->close();
    $conn->close();

    header("Location: view_records.php");
    exit();
}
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
      background: #fae1e1ff; 
      font-family: 'Poppins', sans-serif;
      color: #333;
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
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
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

<?php include "sidebar.php"; ?>

<div class="content-wrapper">
  <h2 class="mb-4 text-center">View Records</h2>

  <!-- 🔍 Search Bar -->
  <div class="search-container">
    <input type="text" id="searchInput" placeholder="Search by name, title, or course...">
    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteLogsModal">
      <i class="bi bi-trash3"></i> Delete Logs
    </button>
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
          <th>Action</th>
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
                <td>
                  <form method='POST' class='deleteForm d-inline'>
                    <input type='hidden' name='record_id' value='{$row['id']}'>
                    <button type='button' class='btn btn-danger btn-sm deleteBtn'>
                      <i class='bi bi-trash'></i>
                    </button>
                  </form>
                </td>
              </tr>";
              $counter++;
          }
        } else {
          echo "<tr><td colspan='13' class='text-center'>No borrow records found.</td></tr>";
        }
        ?>
      </tbody>
    </table>
  </div>

  <!-- 🗑 Delete Logs Modal -->
  <div class="modal fade" id="deleteLogsModal" tabindex="-1" aria-labelledby="deleteLogsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" class="modal-content">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title" id="deleteLogsModalLabel">Select month & year to erase old logs safely.</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="delete_by_period" value="1">
          <div class="mb-3">
            <label class="form-label">Month</label>
            <select class="form-select" name="delete_month" required>
              <option value="">Select month</option>
              <option value="1">January</option>
              <option value="2">February</option>
              <option value="3">March</option>
              <option value="4">April</option>
              <option value="5">May</option>
              <option value="6">June</option>
              <option value="7">July</option>
              <option value="8">August</option>
              <option value="9">September</option>
              <option value="10">October</option>
              <option value="11">November</option>
              <option value="12">December</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Year</label>
            <input type="number" class="form-control" name="delete_year" min="2000" max="<?= date('Y'); ?>" value="<?= date('Y'); ?>" required>
          </div>
          <div class="alert alert-warning mb-0">
            <i class="bi bi-exclamation-triangle-fill me-2"></i>This action cannot be undone. Only logs from the selected month and year will be deleted.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Delete Logs</button>
        </div>
      </form>
    </div>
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

  // 🗑 SweetAlert Delete Confirmation
  document.querySelectorAll('.deleteBtn').forEach(button => {
    button.addEventListener('click', function() {
      const form = this.closest('form');
      Swal.fire({
        title: 'Are you sure?',
        text: "This record will be permanently deleted!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete it!'
      }).then((result) => {
        if (result.isConfirmed) {
          form.submit();
        }
      });
    });
  });
</script>

<!-- ✅ SweetAlert Popup After Action -->
<?php if (isset($_SESSION['message'])): ?>
<script>
Swal.fire({
  icon: '<?= $_SESSION['message_type']; ?>',
  title: '<?= ($_SESSION['message_type'] == "error") ? "Error!" : "Success!"; ?>',
  text: '<?= $_SESSION['message']; ?>',
  confirmButtonColor: '#3085d6',
  confirmButtonText: 'OK'
});
</script>
<?php
unset($_SESSION['message']);
unset($_SESSION['message_type']);
endif;
?>

</body>
</html>
