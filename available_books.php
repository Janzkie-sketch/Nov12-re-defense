<?php
session_start();

// ✅ DATABASE CONNECTION
$servername = "localhost";
$username = "root";
$password = "";
$database = "library_db"; // ⚠️ change this to your actual database name

$conn = new mysqli($servername, $username, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// ✅ HANDLE BORROW FORM SUBMISSION
if (isset($_POST['confirm_borrow'])) {
    $book_id = intval($_POST['book_id']);
    $borrower_id = trim($_POST['borrower_id']);
    $borrower_name = trim($_POST['borrower_name']);
    $course = trim($_POST['course']);
    $copies_borrowed = intval($_POST['copies_borrowed']);
    $return_date = $_POST['return_date'];
    $librarian_username = isset($_SESSION['username']) ? $_SESSION['username'] : 'Unknown';

    // 🧩 Step 1: Get book info
    $book_query = $conn->prepare("SELECT available_copies FROM books WHERE id = ?");
    $book_query->bind_param("i", $book_id);
    $book_query->execute();
    $book_result = $book_query->get_result();
    $book = $book_result->fetch_assoc();

    if (!$book) {
        $_SESSION['message'] = "Book not found!";
        $_SESSION['message_type'] = "error";
        header("Location: available_books.php");
        exit();
    }

    $available = $book['available_copies'];

    // 🧩 Step 2: Validate copies
    if ($copies_borrowed > $available) {
        $_SESSION['message'] = "Not enough copies available!";
        $_SESSION['message_type'] = "error";
        header("Location: available_books.php");
        exit();
    }

    // 🧩 Step 2.5: Validate return date (cannot be in the past)
    $today = date("Y-m-d");
    if ($return_date < $today) {
        $_SESSION['message'] = "Return date cannot be in the past!";
        $_SESSION['message_type'] = "error";
        header("Location: available_books.php");
        exit();
    }

    // 🧩 Step 2.6: Check if borrower has active penalty (only if table exists)
    $check_table = $conn->query("SHOW TABLES LIKE 'overdue_penalties'");
    if ($check_table && $check_table->num_rows > 0) {
        $penalty_check = $conn->prepare("
            SELECT op.*, b.title 
            FROM overdue_penalties op
            JOIN books b ON b.id = op.book_id
            WHERE op.borrower_id = ? AND op.status = 'active'
            LIMIT 1
        ");
        $penalty_check->bind_param("s", $borrower_id);
        $penalty_check->execute();
        $penalty_result = $penalty_check->get_result();
        
        if ($penalty_result->num_rows > 0) {
            $penalty = $penalty_result->fetch_assoc();
            $_SESSION['message'] = "⚠️ Cannot borrow! This borrower has an active penalty: " . htmlspecialchars($penalty['penalty_type']) . " - " . htmlspecialchars($penalty['consequence']);
            $_SESSION['message_type'] = "error";
            $penalty_check->close();
            header("Location: available_books.php");
            exit();
        }
        $penalty_check->close();
    }

    // 🧩 Step 3: Insert into borrow_records
    $insert = $conn->prepare("
        INSERT INTO borrow_records 
        (book_id, borrower_id, borrower_name, borrower_course, date_borrowed, expected_return_date, copies_borrowed, borrow_processed_by)
        VALUES (?, ?, ?, ?, NOW(), ?, ?, ?)
    ");
    $insert->bind_param("issssis", $book_id, $borrower_id, $borrower_name, $course, $return_date, $copies_borrowed, $librarian_username);

    if ($insert->execute()) {
        // 🧩 Step 4: Update available_copies
        $update = $conn->prepare("UPDATE books SET available_copies = available_copies - ? WHERE id = ?");
        $update->bind_param("ii", $copies_borrowed, $book_id);
        $update->execute();

        $_SESSION['message'] = "Book borrowed successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $_SESSION['message'] = "Failed to record borrowing!";
        $_SESSION['message_type'] = "error";
    }

    header("Location: available_books.php");
    exit();
}

// 🧠 HANDLE AJAX PENALTY CHECK
if (isset($_POST['check_penalty'])) {
    $borrower_id = trim($_POST['borrower_id']);
    
    // Check if table exists first
    $check_table = $conn->query("SHOW TABLES LIKE 'overdue_penalties'");
    if ($check_table && $check_table->num_rows > 0) {
        $penalty_check = $conn->prepare("
            SELECT op.*, b.title 
            FROM overdue_penalties op
            JOIN books b ON b.id = op.book_id
            WHERE op.borrower_id = ? AND op.status = 'active'
            LIMIT 1
        ");
        $penalty_check->bind_param("s", $borrower_id);
        $penalty_check->execute();
        $penalty_result = $penalty_check->get_result();
        
        if ($penalty_result->num_rows > 0) {
            $penalty = $penalty_result->fetch_assoc();
            echo json_encode([
                'has_penalty' => true,
                'penalty_type' => $penalty['penalty_type'],
                'consequence' => $penalty['consequence'],
                'book_title' => $penalty['title']
            ]);
        } else {
            echo json_encode(['has_penalty' => false]);
        }
        $penalty_check->close();
    } else {
        // Table doesn't exist, no penalties
        echo json_encode(['has_penalty' => false]);
    }
    exit();
}

// 🧠 HANDLE AJAX SEARCH REQUEST
if (isset($_POST['ajax'])) {
    $search = mysqli_real_escape_string($conn, $_POST['query']);
    $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
    $records_per_page = 10;
    $offset = ($page - 1) * $records_per_page;

    // Build base query
    $base_query = "SELECT * FROM books WHERE available_copies > 0";
    $count_query = "SELECT COUNT(*) AS total FROM books WHERE available_copies > 0";

    if (!empty($search)) {
        $search_condition = " AND (
                      title LIKE '%$search%' OR
                      author LIKE '%$search%' OR
                      publisher LIKE '%$search%' OR
                      year_published LIKE '%$search%' OR
                      status LIKE '%$search%'
                    )";
        $base_query .= $search_condition;
        $count_query .= $search_condition;
    }

    // Get total count
    $total_result = $conn->query($count_query);
    $total_records = $total_result->fetch_assoc()['total'];
    $total_pages = ceil($total_records / $records_per_page);

    // Get paginated results
    $query = $base_query . " ORDER BY title ASC LIMIT $records_per_page OFFSET $offset";
    $result = $conn->query($query);
    $counter = $offset + 1;
    $output = '';

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $disabled = $row['available_copies'] <= 0 ? 'disabled' : '';
            $output .= "
            <tr>
              <td>{$counter}</td>
              <td>{$row['title']}</td>
              <td>{$row['author']}</td>
              <td>{$row['available_copies']}</td>
              <td>{$row['status']}</td>
              <td>{$row['publisher']}</td>
              <td>{$row['year_published']}</td>
              <td>
                <button class='btn btn-primary btn-sm borrowBtn'
                  data-bs-toggle='modal'
                  data-bs-target='#borrowModal'
                  data-id='{$row['id']}'
                  data-title='{$row['title']}'
                  data-copies='{$row['available_copies']}'
                  $disabled>
                  Borrow
                </button>
              </td>
            </tr>";
            $counter++;
        }
    } else {
        $output = "<tr><td colspan='8' class='text-center'>No matching books found.</td></tr>";
    }

    // Add pagination if needed
    if ($total_pages > 1) {
        $output .= "<tr><td colspan='8' class='text-center p-3'>
                      <nav aria-label='Books pagination'>
                        <ul class='pagination justify-content-center pagination-sm'>";
        
        // Previous
        $output .= "<li class='page-item ".($page == 1 ? 'disabled' : '')."'>
                      <a class='page-link' href='#' data-page='".($page - 1)."'>Previous</a>
                    </li>";
        
        // Page numbers
        $start_page = max(1, $page - 2);
        $end_page = min($total_pages, $page + 2);
        
        if ($start_page > 1) {
            $output .= "<li class='page-item'><a class='page-link' href='#' data-page='1'>1</a></li>";
            if ($start_page > 2) $output .= "<li class='page-item disabled'><span class='page-link'>...</span></li>";
        }
        
        for ($i = $start_page; $i <= $end_page; $i++) {
            $active = $i == $page ? 'active' : '';
            $output .= "<li class='page-item $active'><a class='page-link' href='#' data-page='$i'>$i</a></li>";
        }
        
        if ($end_page < $total_pages) {
            if ($end_page < $total_pages - 1) $output .= "<li class='page-item disabled'><span class='page-link'>...</span></li>";
            $output .= "<li class='page-item'><a class='page-link' href='#' data-page='$total_pages'>$total_pages</a></li>";
        }
        
        // Next
        $output .= "<li class='page-item ".($page == $total_pages ? 'disabled' : '')."'>
                      <a class='page-link' href='#' data-page='".($page + 1)."'>Next</a>
                    </li>";
        
        $output .= "</ul>
                    <div class='text-center mt-2 text-muted small'>
                      Showing ".($offset + 1)." to ".min($offset + $records_per_page, $total_records)." of $total_records records
                    </div>
                    </nav>
                  </td></tr>";
    }

    echo $output;
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <title>Available Books</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <style>
    body { 
      background: #f8f9fa; 
    }

    .title { 
      font-weight: 700; 
      color: black; 
    }
    .book-table thead { 
      background: #212529; 
      color: white; 
    }
    .content {  
      margin-left: 250px;
      background: white;
      border-radius: 15px;
      box-shadow: 0 2px 8px rgba(0,0,0,0.1);
      margin-top: 50px;
      max-width: 1250px;
      padding: 30px;
    }
    .search-bar { 
      max-width: 400px; 
      margin-bottom: 20px; 
    }
    .table thead th { 
      background-color: #212529; 
      color: #fff; }
  </style>
</head>
<body>

<?php include "user_sidebar.php"; ?>
  
<div class="content"> 
  <h2 class="mb-4 title">Borrow Books</h2>

  <!-- ✅ Search Bar -->
  <div class="d-flex search-bar">
    <input type="text" id="search" class="form-control me-2" placeholder="Search books...">
  </div>

  <table class="table table-bordered table-striped text-center align-middle">
    <thead>
      <tr>
        <th></th>
        <th>Book Title</th>
        <th>Book Author</th>
        <th>Copies</th>
        <th>Status</th>
        <th>Publisher</th>
        <th>Year Published</th>
        <th>Action</th>
      </tr>
    </thead>
    <tbody id="book-data">
      <tr><td colspan="8">Loading available books...</td></tr>
    </tbody>
  </table>
</div>

<!-- ✅ Borrow Modal -->
<div class="modal fade" id="borrowModal" tabindex="-1" aria-labelledby="borrowModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <div class="modal-header bg-danger text-white">
          <h5 class="modal-title" id="borrowModalLabel">Borrow Book</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" name="book_id" id="bookIdInput">

          <div class="mb-3">
            <label class="form-label">Book Title</label>
            <input type="text" class="form-control" id="bookTitleInput" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label">Borrower ID</label>
            <input type="text" name="borrower_id" id="borrowerIdInput" class="form-control" 
                   maxlength="7" placeholder="Enter 7-digit ID" required>
            <div class="form-text text-muted">7 digits only, numbers only</div>
            <div id="penaltyWarning" class="alert alert-danger mt-2" style="display:none;">
              <i class="bi bi-exclamation-triangle-fill"></i>
              <strong>Active Penalty Found!</strong>
              <div id="penaltyDetails" class="mt-2"></div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Borrower Name</label>
            <input type="text" name="borrower_name" class="form-control" required>
          </div>

          <div class="mb-3">
            <label class="form-label">Course</label>
            <select name="course" class="form-select" required>
              <option value=""></option>
              <option value="BSIT">BSIT - Information Technology</option>
              <option value="BSCRIM">BSCRIM - Criminology</option>
              <option value="BECED">BECED - Early Childhood Education</option>
              <option value="BSHM">BSHM - Hospitality Management</option>
              <option value="BEED">BEED - Elementary Education</option>
              <option value="BPA">BPA - Public Administration</option>
              <option value="BSA">BSA - Entrepreneurship</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Copies to Borrow (Max <span id="maxCopiesDisplay"></span>)</label>
            <input type="number" name="copies_borrowed" id="copiesInput" class="form-control" min="1" required onkeydown="return false;">
          </div>

          <div class="mb-3">
            <label class="form-label">Return Date</label>
            <input type="date" name="return_date" id="returnDateInput" class="form-control" required min="<?= date('Y-m-d'); ?>">
            <small class="form-text text-danger" id="dateError" style="display:none;">Return date cannot be in the past!</small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="confirm_borrow" class="btn btn-primary" id="confirmBorrowBtn">Confirm Borrow</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- ✅ Borrow Modal JS -->
<script>
const borrowModal = document.getElementById('borrowModal');
borrowModal.addEventListener('show.bs.modal', event => {
  const button = event.relatedTarget;
  const bookId = button.getAttribute('data-id');
  const bookTitle = button.getAttribute('data-title');
  const copies = button.getAttribute('data-copies');

  document.getElementById('bookIdInput').value = bookId;
  document.getElementById('bookTitleInput').value = bookTitle;
  document.getElementById('maxCopiesDisplay').innerText = copies;
  document.getElementById('copiesInput').max = copies;
});

// ✅ Only allow numeric input & 7 digits
const borrowerIdInput = document.getElementById('borrowerIdInput');
const penaltyWarning = document.getElementById('penaltyWarning');
const penaltyDetails = document.getElementById('penaltyDetails');
const confirmBorrowBtn = document.getElementById('confirmBorrowBtn');
let hasPenalty = false;

borrowerIdInput.addEventListener('input', function() {
  this.value = this.value.replace(/\D/g, '');
  if (this.value.length > 7) this.value = this.value.slice(0, 7);
  
  // Check for penalty when borrower ID is 7 digits
  if (this.value.length === 7) {
    checkPenalty(this.value);
  } else {
    penaltyWarning.style.display = 'none';
    confirmBorrowBtn.disabled = false;
    hasPenalty = false;
  }
});

// ✅ Check penalty via AJAX
function checkPenalty(borrowerId) {
  $.ajax({
    url: "available_books.php",
    method: "POST",
    data: { check_penalty: 1, borrower_id: borrowerId },
    dataType: "json",
    success: function(response) {
      if (response.has_penalty) {
        hasPenalty = true;
        penaltyWarning.style.display = 'block';
        penaltyDetails.innerHTML = `
          <strong>Penalty Type:</strong> ${response.penalty_type}<br>
          <strong>Consequence:</strong> ${response.consequence}<br>
          <strong>Related Book:</strong> ${response.book_title}<br>
          <small class="text-muted">This borrower cannot borrow books until the penalty is resolved.</small>
        `;
        confirmBorrowBtn.disabled = true;
        confirmBorrowBtn.innerHTML = '<i class="bi bi-x-circle"></i> Cannot Borrow (Penalty Active)';
      } else {
        hasPenalty = false;
        penaltyWarning.style.display = 'none';
        confirmBorrowBtn.disabled = false;
        confirmBorrowBtn.innerHTML = 'Confirm Borrow';
      }
    },
    error: function() {
      console.error('Error checking penalty');
    }
  });
}

// ✅ Validate return date (cannot be in the past)
const returnDateInput = document.getElementById('returnDateInput');
const dateError = document.getElementById('dateError');
const today = new Date().toISOString().split('T')[0];
returnDateInput.setAttribute('min', today);

returnDateInput.addEventListener('change', function() {
  const selectedDate = this.value;
  if (selectedDate < today) {
    dateError.style.display = 'block';
    this.value = today;
    Swal.fire({
      icon: 'error',
      title: 'Invalid Date!',
      text: 'Return date cannot be in the past!',
      confirmButtonColor: '#d33'
    });
  } else {
    dateError.style.display = 'none';
  }
});

// ✅ Validate on form submit
document.querySelector('#borrowModal form').addEventListener('submit', function(e) {
  const selectedDate = returnDateInput.value;
  if (selectedDate < today) {
    e.preventDefault();
    dateError.style.display = 'block';
    Swal.fire({
      icon: 'error',
      title: 'Invalid Date!',
      text: 'Return date cannot be in the past!',
      confirmButtonColor: '#d33'
    });
    return false;
  }
  
  // Check penalty again before submit
  if (hasPenalty) {
    e.preventDefault();
    Swal.fire({
      icon: 'error',
      title: 'Cannot Borrow!',
      html: 'This borrower has an active penalty and cannot borrow books.<br>Please resolve the penalty first.',
      confirmButtonColor: '#d33'
    });
    return false;
  }
});

// Reset penalty warning when modal is closed
borrowModal.addEventListener('hidden.bs.modal', function() {
  penaltyWarning.style.display = 'none';
  penaltyDetails.innerHTML = '';
  confirmBorrowBtn.disabled = false;
  confirmBorrowBtn.innerHTML = 'Confirm Borrow';
  hasPenalty = false;
  borrowerIdInput.value = '';
});
</script>

<!-- ✅ Live Search (AJAX) -->
<script>
$(document).ready(function(){
  let currentPage = 1;
  
  function loadBooks(query = '', page = 1) {
    currentPage = page;
    $.ajax({
      url: "available_books.php",
      method: "POST",
      data: { ajax: 1, query: query, page: page },
      success: function(data) {
        $("#book-data").html(data);
      }
    });
  }
  
  loadBooks('', 1);
  
  $("#search").on("keyup", function(){
    var term = $(this).val();
    loadBooks(term, 1);
  });

  // Pagination click handler
  $(document).on("click", ".pagination .page-link", function(e) {
    e.preventDefault();
    const page = $(this).data("page");
    if (page && page > 0) {
      loadBooks($("#search").val(), page);
    }
  });
});
</script>

<!-- ✅ SweetAlert Messages -->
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
