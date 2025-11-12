<?php
session_start();
include "db.php";

// Handle apply penalty
if (isset($_POST['apply_penalty'])) {
    // Check if table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'overdue_penalties'");
    if (!$check_table || $check_table->num_rows == 0) {
        $_SESSION['message'] = "Error: The overdue_penalties table does not exist. Please run the SQL script to create it.";
        $_SESSION['message_type'] = "error";
        header("Location: LB.penalty.php");
        exit();
    }

    $borrow_record_id = intval($_POST['borrow_record_id']);
    $borrower_id = trim($_POST['borrower_id']);
    $borrower_name = trim($_POST['borrower_name']);
    $book_id = intval($_POST['book_id']);
    $days_overdue = intval($_POST['days_overdue']);
    $penalty_type = trim($_POST['penalty_type']);
    $consequence = trim($_POST['consequence']);
    $added_by = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown';
    $date_added = date('Y-m-d H:i:s');

    // Check if penalty already exists for this borrow record
    $check = $conn->prepare("SELECT id FROM overdue_penalties WHERE borrow_record_id = ? AND status = 'active'");
    $check->bind_param("i", $borrow_record_id);
    $check->execute();
    $result = $check->get_result();

    if ($result->num_rows > 0) {
        $_SESSION['message'] = "Penalty already applied for this borrower!";
        $_SESSION['message_type'] = "error";
    } else {
        // Insert penalty
        $insert = $conn->prepare("
            INSERT INTO overdue_penalties 
            (borrow_record_id, borrower_id, borrower_name, book_id, days_overdue, penalty_type, consequence, status, date_added, added_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)
        ");
        $insert->bind_param("issiissss", $borrow_record_id, $borrower_id, $borrower_name, $book_id, $days_overdue, $penalty_type, $consequence, $date_added, $added_by);

        if ($insert->execute()) {
            $_SESSION['message'] = "Penalty applied successfully!";
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "Error applying penalty: " . $conn->error;
            $_SESSION['message_type'] = "error";
        }
        $insert->close();
    }
    $check->close();

    header("Location: LB.penalty.php");
    exit();
}

// Handle remove/resolve penalty
if (isset($_POST['resolve_penalty'])) {
    // Check if table exists
    $check_table = $conn->query("SHOW TABLES LIKE 'overdue_penalties'");
    if (!$check_table || $check_table->num_rows == 0) {
        $_SESSION['message'] = "Error: The overdue_penalties table does not exist. Please run the SQL script to create it.";
        $_SESSION['message_type'] = "error";
        header("Location: LB.penalty.php");
        exit();
    }

    $penalty_id = intval($_POST['penalty_id']);
    $update = $conn->prepare("UPDATE overdue_penalties SET status = 'resolved', date_resolved = NOW() WHERE id = ?");
    $update->bind_param("i", $penalty_id);

    if ($update->execute()) {
        $_SESSION['message'] = "Penalty resolved successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Error resolving penalty!";
        $_SESSION['message_type'] = "error";
    }
    $update->close();

    header("Location: LB.penalty.php");
    exit();
}

// Check if penalty table exists
$table_exists = false;
$check_table = $conn->query("SHOW TABLES LIKE 'overdue_penalties'");
if ($check_table && $check_table->num_rows > 0) {
    $table_exists = true;
}

// Get overdue borrowers (not yet returned and past expected date)
$today = date("Y-m-d");
$overdue_query = "
    SELECT br.*, b.title, b.author,
           DATEDIFF('$today', br.expected_return_date) AS days_overdue";
           
if ($table_exists) {
    $overdue_query .= ",
           CASE 
               WHEN EXISTS (SELECT 1 FROM overdue_penalties op WHERE op.borrow_record_id = br.id AND op.status = 'active')
               THEN 'penalized'
               ELSE 'not_penalized'
           END AS penalty_status";
} else {
    $overdue_query .= ", 'not_penalized' AS penalty_status";
}

$overdue_query .= "
    FROM borrow_records br
    JOIN books b ON b.id = br.book_id
    WHERE br.actual_return_date IS NULL 
      AND br.expected_return_date < '$today'
    ORDER BY br.expected_return_date ASC
";
$overdue_result = $conn->query($overdue_query);

// Get active penalties (only if table exists)
$penalties_result = null;
if ($table_exists) {
    $penalties_query = "
        SELECT op.*, b.title, b.author, br.expected_return_date
        FROM overdue_penalties op
        JOIN books b ON b.id = op.book_id
        JOIN borrow_records br ON br.id = op.borrow_record_id
        WHERE op.status = 'active'
        ORDER BY op.date_added DESC
    ";
    $penalties_result = $conn->query($penalties_query);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Overdue Borrowers - Penalty Management</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

    .card {
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.15);
      border-radius: 15px;
      border: none;
      margin-bottom: 2rem;
    }

    .card-header {
      background: linear-gradient(135deg, #dc3545, #c82333);
      color: white;
      border-radius: 15px 15px 0 0 !important;
      padding: 1rem 1.5rem;
    }

    .table thead th {
      background-color: #212529;
      color: white;
      text-align: center;
    }

    .badge-overdue {
      background-color: #dc3545;
      color: white;
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-weight: bold;
    }

    .badge-penalized {
      background-color: #ffc107;
      color: #000;
      padding: 0.25rem 0.75rem;
      border-radius: 15px;
    }

    .btn-penalty {
      background: linear-gradient(135deg, #ff6b6b, #ee5a6f);
      border: none;
      color: white;
      transition: all 0.3s ease;
    }

    .btn-penalty:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 8px rgba(255, 107, 107, 0.3);
      color: white;
    }

    .penalized-row {
      background-color: #fff3cd !important;
    }
  </style>
</head>
<body>

  <?php 
  // Check if admin or librarian
  $is_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
  if ($is_admin) {
    include "sidebar.php";
  } else {
    include "user_sidebar.php";
  }
  ?>

  <div class="content">
    <h2 class="mb-4 text-center">
      <i class="bi bi-exclamation-triangle-fill text-danger"></i> 
      Overdue Borrowers List
    </h2>

    <!-- Table Not Found Warning -->
    <?php if (!$table_exists): ?>
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
      <h5 class="alert-heading"><i class="bi bi-exclamation-triangle"></i> Database Table Not Found!</h5>
      <p>The <strong>overdue_penalties</strong> table does not exist in your database. Please run the SQL script to create it.</p>
      <hr>
      <p class="mb-0">
        <strong>Instructions:</strong><br>
        1. Open phpMyAdmin or your MySQL client<br>
        2. Select your database (<code>library_db</code>)<br>
        3. Go to the SQL tab<br>
        4. Copy and paste the contents of <code>create_penalty_table.sql</code><br>
        5. Click "Go" to execute the SQL<br>
        6. Refresh this page
      </p>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
    <?php endif; ?>

    <!-- ACTIVE PENALTIES SECTION -->
    <?php if ($table_exists && $penalties_result && $penalties_result->num_rows > 0): ?>
    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">
          <i class="bi bi-shield-exclamation"></i> Active Penalties (<?= $penalties_result->num_rows ?>)
        </h5>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-bordered table-striped">
            <thead>
              <tr>
                <th>#</th>
                <th>Borrower ID</th>
                <th>Borrower Name</th>
                <th>Book Title</th>
                <th>Days Overdue</th>
                <th>Penalty Type</th>
                <th>Consequence</th>
                <th>Date Added</th>
                <th>Added By</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $penalties_result->data_seek(0);
              $counter = 1;
              while ($penalty = $penalties_result->fetch_assoc()):
              ?>
                <tr class="penalized-row">
                  <td><?= $counter ?></td>
                  <td><?= htmlspecialchars($penalty['borrower_id']) ?></td>
                  <td><?= htmlspecialchars($penalty['borrower_name']) ?></td>
                  <td><?= htmlspecialchars($penalty['title']) ?></td>
                  <td>
                    <span class="badge bg-danger"><?= $penalty['days_overdue'] ?> days</span>
                  </td>
                  <td><?= htmlspecialchars($penalty['penalty_type']) ?></td>
                  <td><?= htmlspecialchars($penalty['consequence']) ?></td>
                  <td><?= date('Y-m-d', strtotime($penalty['date_added'])) ?></td>
                  <td><?= htmlspecialchars($penalty['added_by']) ?></td>
                  <td>
                    <form method="POST" style="display: inline;">
                      <input type="hidden" name="penalty_id" value="<?= $penalty['id'] ?>">
                      <button type="submit" name="resolve_penalty" class="btn btn-success btn-sm" 
                              onclick="return confirm('Resolve this penalty? Borrower will be able to borrow again.')">
                        <i class="bi bi-check-circle"></i> Resolve
                      </button>
                    </form>
                  </td>
                </tr>
              <?php
              $counter++;
              endwhile;
              ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- OVERDUE BORROWERS SECTION -->
    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">
          <i class="bi bi-clock-history"></i> Overdue Borrowers (<?= $overdue_result->num_rows ?>)
        </h5>
      </div>
      <div class="card-body">
        <?php if ($overdue_result && $overdue_result->num_rows > 0): ?>
        <div class="table-responsive">
          <table class="table table-bordered table-striped">
            <thead>
              <tr>
                <th>#</th>
                <th>Borrower ID</th>
                <th>Borrower Name</th>
                <th>Course</th>
                <th>Book Title</th>
                <th>Author</th>
                <th>Date Borrowed</th>
                <th>Expected Return</th>
                <th>Days Overdue</th>
                <th>Copies</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $overdue_result->data_seek(0);
              $counter = 1;
              while ($overdue = $overdue_result->fetch_assoc()):
                $is_penalized = $overdue['penalty_status'] === 'penalized';
                $row_class = $is_penalized ? 'penalized-row' : '';
              ?>
                <tr class="<?= $row_class ?>">
                  <td><?= $counter ?></td>
                  <td><?= htmlspecialchars($overdue['borrower_id']) ?></td>
                  <td><?= htmlspecialchars($overdue['borrower_name']) ?></td>
                  <td><?= htmlspecialchars($overdue['borrower_course']) ?></td>
                  <td><?= htmlspecialchars($overdue['title']) ?></td>
                  <td><?= htmlspecialchars($overdue['author']) ?></td>
                  <td><?= $overdue['date_borrowed'] ?></td>
                  <td><?= $overdue['expected_return_date'] ?></td>
                  <td>
                    <span class="badge bg-danger"><?= $overdue['days_overdue'] ?> days</span>
                  </td>
                  <td><?= $overdue['copies_borrowed'] ?></td>
                  <td>
                    <?php if ($is_penalized): ?>
                      <span class="badge badge-penalized">Penalized</span>
                    <?php else: ?>
                      <span class="badge bg-warning">Pending</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!$is_penalized && $table_exists): ?>
                      <button type="button" class="btn btn-penalty btn-sm" 
                              data-bs-toggle="modal" 
                              data-bs-target="#penaltyModal"
                              data-borrow-id="<?= $overdue['id'] ?>"
                              data-borrower-id="<?= htmlspecialchars($overdue['borrower_id'], ENT_QUOTES) ?>"
                              data-borrower-name="<?= htmlspecialchars($overdue['borrower_name'], ENT_QUOTES) ?>"
                              data-book-id="<?= $overdue['book_id'] ?>"
                              data-book-title="<?= htmlspecialchars($overdue['title'], ENT_QUOTES) ?>"
                              data-days-overdue="<?= $overdue['days_overdue'] ?>">
                        <i class="bi bi-exclamation-triangle"></i> Penalty
                      </button>
                    <?php elseif ($is_penalized): ?>
                      <span class="text-muted">Already Penalized</span>
                    <?php else: ?>
                      <span class="text-muted">Table Not Created</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php
              $counter++;
              endwhile;
              ?>
            </tbody>
          </table>
        </div>
        <?php else: ?>
          <div class="alert alert-info text-center">
            <i class="bi bi-info-circle"></i> No overdue borrowers at this time.
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- PENALTY MODAL -->
  <div class="modal fade" id="penaltyModal" tabindex="-1" aria-labelledby="penaltyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <form method="POST">
          <div class="modal-header bg-danger text-white">
            <h5 class="modal-title" id="penaltyModalLabel">
              <i class="bi bi-exclamation-triangle"></i> Apply Penalty
            </h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="borrow_record_id" id="penaltyBorrowId">
            <input type="hidden" name="borrower_id" id="penaltyBorrowerId">
            <input type="hidden" name="borrower_name" id="penaltyBorrowerName">
            <input type="hidden" name="book_id" id="penaltyBookId">
            <input type="hidden" name="days_overdue" id="penaltyDaysOverdue">

            <div class="row mb-3">
              <div class="col-md-6">
                <label class="form-label"><strong>Borrower ID</strong></label>
                <input type="text" class="form-control" id="displayBorrowerId" readonly>
              </div>
              <div class="col-md-6">
                <label class="form-label"><strong>Borrower Name</strong></label>
                <input type="text" class="form-control" id="displayBorrowerName" readonly>
              </div>
            </div>

            <div class="row mb-3">
              <div class="col-md-8">
                <label class="form-label"><strong>Book Title</strong></label>
                <input type="text" class="form-control" id="displayBookTitle" readonly>
              </div>
              <div class="col-md-4">
                <label class="form-label"><strong>Days Overdue</strong></label>
                <input type="text" class="form-control" id="displayDaysOverdue" readonly>
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label"><strong>Penalty Type <span class="text-danger">*</span></strong></label>
              <select name="penalty_type" class="form-select" id="penaltyType" required>
                <option value="">Select penalty type...</option>
                <option value="Borrowing Restricted">Borrowing Restricted</option>
                <option value="Warning">Warning</option>
                <option value="Fine Required">Fine Required</option>
                <option value="Suspension">Suspension</option>
                <option value="Other">Other</option>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label"><strong>Consequence <span class="text-danger">*</span></strong></label>
              <textarea name="consequence" class="form-control" rows="3" 
                        placeholder="Describe the consequence (e.g., Cannot borrow books until penalty is resolved, Warning given, etc.)" 
                        required></textarea>
              <small class="form-text text-muted">
                This will be shown when the borrower tries to borrow books.
              </small>
            </div>

            <div class="alert alert-warning">
              <i class="bi bi-info-circle"></i> 
              <strong>Note:</strong> Once penalty is applied, the borrower will not be able to borrow books until the penalty is resolved.
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" name="apply_penalty" class="btn btn-danger">
              <i class="bi bi-exclamation-triangle"></i> Apply Penalty
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

  <script>
    // Handle penalty modal
    const penaltyModal = document.getElementById('penaltyModal');
    penaltyModal.addEventListener('show.bs.modal', function (event) {
      const button = event.relatedTarget;
      const borrowId = button.getAttribute('data-borrow-id');
      const borrowerId = button.getAttribute('data-borrower-id');
      const borrowerName = button.getAttribute('data-borrower-name');
      const bookId = button.getAttribute('data-book-id');
      const bookTitle = button.getAttribute('data-book-title');
      const daysOverdue = button.getAttribute('data-days-overdue');

      document.getElementById('penaltyBorrowId').value = borrowId;
      document.getElementById('penaltyBorrowerId').value = borrowerId;
      document.getElementById('penaltyBorrowerName').value = borrowerName;
      document.getElementById('penaltyBookId').value = bookId;
      document.getElementById('penaltyDaysOverdue').value = daysOverdue;

      document.getElementById('displayBorrowerId').value = borrowerId;
      document.getElementById('displayBorrowerName').value = borrowerName;
      document.getElementById('displayBookTitle').value = bookTitle;
      document.getElementById('displayDaysOverdue').value = daysOverdue + ' days';
    });

    // Auto-fill consequence based on penalty type
    document.getElementById('penaltyType').addEventListener('change', function() {
      const consequenceField = document.querySelector('textarea[name="consequence"]');
      const penaltyType = this.value;

      if (penaltyType === 'Borrowing Restricted') {
        consequenceField.value = 'Cannot borrow books until penalty is resolved. Please return the overdue book and contact the librarian.';
      } else if (penaltyType === 'Warning') {
        consequenceField.value = 'Warning issued for overdue book. Please return the book immediately to avoid further penalties.';
      } else if (penaltyType === 'Fine Required') {
        consequenceField.value = 'Fine required for overdue book. Please pay the fine and return the book to resolve this penalty.';
      } else if (penaltyType === 'Suspension') {
        consequenceField.value = 'Borrowing privileges suspended due to overdue book. Please contact the librarian to resolve this issue.';
      } else if (penaltyType === 'Other') {
        consequenceField.value = '';
      }
    });
  </script>

  <!-- SweetAlert Messages -->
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

