<?php
session_start();
include "db.php";

// ✅ Helper: Prevent future dates
function is_future_date($date) {
    $today = date('Y-m-d');
    return $date > $today;
}

// ADD BOOK
if (isset($_POST['add'])) {
    $title = trim($_POST['title']);
    $author = $_POST['author'];
    $isbn = $_POST['isbn'];
    $publisher = $_POST['publisher'];
    $year_published = $_POST['year_published'];
    $available_copies = $_POST['available_copies'];

    // ❌ Prevent future year published
    if (is_future_date($year_published)) {
        $_SESSION['message'] = "❌ Invalid Year Published! It cannot be a future date.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    // ❌ Check duplicate TITLE
    $check_title = $conn->prepare("SELECT * FROM books WHERE title = ?");
    $check_title->bind_param("s", $title);
    $check_title->execute();
    $title_result = $check_title->get_result();

    if ($title_result->num_rows > 0) {
        $_SESSION['message'] = "❌ A book with this title already exists!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    // ❌ Check duplicate ISBN
    $check_isbn = $conn->prepare("SELECT * FROM books WHERE isbn = ?");
    $check_isbn->bind_param("s", $isbn);
    $check_isbn->execute();
    $isbn_result = $check_isbn->get_result();

    if ($isbn_result->num_rows > 0) {
        $_SESSION['message'] = "❌ ISBN already exists! Please use a unique number.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");  
        exit();
    }

    // ✅ Insert new book
    $sql = "INSERT INTO books (title, author, isbn, publisher, year_published, available_copies, status) 
            VALUES ('$title', '$author', '$isbn', '$publisher', '$year_published', '$available_copies', 'Available')";
    $conn->query($sql);

    $_SESSION['message'] = "Book added successfully!";
    $_SESSION['message_type'] = "success";
    header("Location: manage_books.php");
    exit();
}

// UPDATE BOOK
if (isset($_POST['update'])) {
    $id = $_POST['id'];
    $title = trim($_POST['title']);
    $author = $_POST['author'];
    $isbn = $_POST['isbn'];
    $publisher = $_POST['publisher'];
    $year_published = $_POST['year_published'];
    $available_copies = $_POST['available_copies'];

    // ❌ Prevent future date on update
    if (is_future_date($year_published)) {
        $_SESSION['message'] = "❌ Invalid Year Published! It cannot be in the future.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php?edit=$id");
        exit();
    }

    // ❌ Check if another book has the same title
    $check_title = $conn->prepare("SELECT * FROM books WHERE title = ? AND id != ?");
    $check_title->bind_param("si", $title, $id);
    $check_title->execute();
    $title_result = $check_title->get_result();

    if ($title_result->num_rows > 0) {
        $_SESSION['message'] = "❌ Cannot update! Another book with this title already exists.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php?edit=$id");
        exit();
    }

    // ❌ Check if another book has the same ISBN
    $check_isbn = $conn->prepare("SELECT * FROM books WHERE isbn = ? AND id != ?");
    $check_isbn->bind_param("si", $isbn, $id);
    $check_isbn->execute();
    $isbn_result = $check_isbn->get_result();

    if ($isbn_result->num_rows > 0) {
        $_SESSION['message'] = "❌ Cannot update! Another book with this ISBN already exists.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php?edit=$id");
        exit();
    }

    // ✅ Proceed with update
    $conn->query("UPDATE books 
                  SET title='$title', author='$author', isbn='$isbn', publisher='$publisher', 
                      year_published='$year_published', available_copies='$available_copies' 
                  WHERE id=$id");

    $_SESSION['message'] = "Book updated successfully!";
    $_SESSION['message_type'] = "info";
    header("Location: manage_books.php");
    exit();
}

// DELETE BOOK
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $conn->query("DELETE FROM borrow_records WHERE book_id=$id");
    $conn->query("DELETE FROM books WHERE id=$id");

    $_SESSION['message'] = " Book deleted successfully!";
    $_SESSION['message_type'] = "success";
    header("Location: manage_books.php");
    exit();
}

// MARK BOOK AS DAMAGED
if (isset($_POST['mark_damaged'])) {
    $book_id = intval($_POST['book_id']);
    $damaged_copies = intval($_POST['damaged_copies']);
    $damage_reason = trim($_POST['damage_reason']);

    // Validate inputs
    if ($damaged_copies <= 0) {
        $_SESSION['message'] = "❌ Number of damaged copies must be greater than 0!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    if (empty($damage_reason)) {
        $_SESSION['message'] = "❌ Please provide a reason for the damage!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    if (strlen($damage_reason) > 50) {
        $_SESSION['message'] = "❌ Reason cannot exceed 50 characters!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    // Get book details
    $book_query = $conn->prepare("SELECT * FROM books WHERE id = ?");
    $book_query->bind_param("i", $book_id);
    $book_query->execute();
    $book_result = $book_query->get_result();
    
    if ($book_result->num_rows == 0) {
        $_SESSION['message'] = "❌ Book not found!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    $book = $book_result->fetch_assoc();

    // Check if damaged copies exceed available copies
    if ($damaged_copies > $book['available_copies']) {
        $_SESSION['message'] = "❌ Number of damaged copies cannot exceed available copies ({$book['available_copies']})!";
        $_SESSION['message_type'] = "error";
        header("Location: manage_books.php");
        exit();
    }

    // Start transaction
    $conn->begin_transaction();

    try {
        // Insert into damage_books with current date
        $date_damaged = date('Y-m-d');
        $insert_damaged = $conn->prepare("
            INSERT INTO damage_books (book_title, author, isbn, publisher, year_published, available_copies, book_issue, date_damaged)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert_damaged->bind_param(
            "sssssiss",
            $book['title'],
            $book['author'],
            $book['isbn'],
            $book['publisher'],
            $book['year_published'],
            $damaged_copies,
            $damage_reason,
            $date_damaged
        );
        $insert_damaged->execute();
        $insert_damaged->close();

        // Update available copies in books table
        $new_available = $book['available_copies'] - $damaged_copies;
        $update_book = $conn->prepare("UPDATE books SET available_copies = ? WHERE id = ?");
        $update_book->bind_param("ii", $new_available, $book_id);
        $update_book->execute();
        $update_book->close();

        // Update status if no copies available
        if ($new_available <= 0) {
            $update_status = $conn->prepare("UPDATE books SET status = 'Unavailable' WHERE id = ?");
            $update_status->bind_param("i", $book_id);
            $update_status->execute();
            $update_status->close();
        }

        $conn->commit();

        $_SESSION['message'] = " Book marked as damaged successfully!";
        $_SESSION['message_type'] = "success";
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['message'] = "❌ Error: " . $e->getMessage();
        $_SESSION['message_type'] = "error";
    }

    header("Location: manage_books.php");
    exit();
}

// GET BOOK DATA FOR EDIT
$editData = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $editData = $conn->query("SELECT * FROM books WHERE id=$id")->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <title>Manage Books</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body {
      background: #fae1e1ff; 
      font-family: 'Poppins', sans-serif;
      color: #333;
    }
    .table thead th {
      background-color: #212529;
      color: #fff;
    }
  </style>
</head>
<body>

<?php include "sidebar.php"; ?>

<div class="content">
  <h2 class="mb-5 text-center"> Manage Books</h2>

  <!-- ADD / EDIT FORM -->
  <div class="card p-4 mb-4">
    <form method="POST">
      <input type="hidden" name="id" value="<?= $editData['id'] ?? '' ?>">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Book Title</label>
          <input type="text" name="title" value="<?= $editData['title'] ?? '' ?>" class="form-control" required>
        </div>

        <div class="col-md-4">
          <label class="form-label">Author</label>
          <input type="text" name="author" value="<?= $editData['author'] ?? '' ?>" class="form-control" required>
        </div>

        <div class="col-md-4">
          <label class="form-label">ISBN</label>
          <input type="number" name="isbn" id="isbn" value="<?= $editData['isbn'] ?? '' ?>" class="form-control" 
                 oninput="if(this.value.length > 5) this.value = this.value.slice(0, 5);" required>
        </div>

        <div class="col-md-4">
          <label class="form-label">Publisher</label>
          <input type="text" name="publisher" value="<?= $editData['publisher'] ?? '' ?>" class="form-control" required>
        </div>

        <div class="col-md-4">
          <label class="form-label">Year Published</label>
          <!-- ✅ Prevent selecting future date -->
          <input type="date" name="year_published" 
                 value="<?= $editData['year_published'] ?? '' ?>" 
                 class="form-control" required 
                 max="<?= date('Y-m-d'); ?>">
        </div>

        <div class="col-md-4">
          <label class="form-label">Available Copies</label>
          <input type="number" name="available_copies" value="<?= $editData['available_copies'] ?? '' ?>" class="form-control" min="0" max="20" required>
        </div>

        <div class="col-md-12 d-flex gap-2 mt-3">
          <?php if ($editData): ?>
            <button type="submit" name="update" class="btn btn-success">
              <i class="bi bi-check2-circle"></i> Update
            </button>
            <a href="manage_books.php" class="btn btn-outline-secondary">
              <i class="bi bi-x-circle"></i> Cancel
            </a>
          <?php else: ?>
            <button type="submit" name="add" class="btn btn-primary">
              <i class="bi bi-plus-circle"></i> Add Book
            </button>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>

  <!-- SEARCH -->
  <div class="mb-3 d-flex justify-content-end">
    <input type="text" id="searchInput" class="form-control form-control-sm" style="max-width: 330px;" placeholder="Search books...">
  </div>

  <!-- BOOKS TABLE -->
  <div class="table-responsive rounded shadow-sm">
    <table class="table table-bordered table-striped" id="booksTable">
      <thead>
        <tr>
          <th></th>
          <th>Title</th>
          <th>Author</th>
          <th>Available Copies</th> 
          <th>Status</th>
          <th>ISBN</th>
          <th>Publisher</th>
          <th>Year Published</th>
          <th class="text-center">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php
        // Pagination setup
        $records_per_page = 10;
        $current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $edit_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
        $offset = ($current_page - 1) * $records_per_page;

        // Get total records
        $total_records_query = $conn->query("SELECT COUNT(*) AS total FROM books");
        $total_records = $total_records_query->fetch_assoc()['total'];
        $total_pages = ceil($total_records / $records_per_page);

        // Get paginated records
        $result = $conn->query("SELECT * FROM books ORDER BY id DESC LIMIT $records_per_page OFFSET $offset");
        if ($result && $result->num_rows > 0) {
          $counter = $offset + 1;
          while ($row = $result->fetch_assoc()) {
            echo "<tr>
                    <td>{$counter}</td>
                    <td>{$row['title']}</td>
                    <td>{$row['author']}</td>
                    <td>{$row['available_copies']}</td>
                    <td><span class='badge bg-" . ($row['status'] == 'Available' ? "success" : "danger") . "'>{$row['status']}</span></td>
                    <td>{$row['isbn']}</td>
                    <td>{$row['publisher']}</td>
                    <td>{$row['year_published']}</td>
                    <td class='text-center'>
                      <a href='manage_books.php?edit={$row['id']}" . ($current_page > 1 ? "&page=$current_page" : "") . "' class='btn btn-warning btn-sm'><i class='bi bi-pencil-square'></i></a>
                      <a href='manage_books.php?delete={$row['id']}' class='btn btn-danger btn-sm btn-delete'><i class='bi bi-trash'></i></a>
                      <button type='button' class='btn btn-secondary btn-sm markDamagedBtn' 
                              data-book-id='{$row['id']}'
                              data-book-title='" . htmlspecialchars($row['title'], ENT_QUOTES) . "'
                              data-book-author='" . htmlspecialchars($row['author'], ENT_QUOTES) . "'
                              data-book-isbn='{$row['isbn']}'
                              data-book-publisher='" . htmlspecialchars($row['publisher'], ENT_QUOTES) . "'
                              data-book-year='{$row['year_published']}'
                              data-available-copies='{$row['available_copies']}'
                              title='Mark as Damaged'>
                        <i class='bi bi-book-half'></i>
                      </button>
                    </td>
                  </tr>";
            $counter++;
          }
        } else {
          echo "<tr><td colspan='9' class='text-center text-muted'>No books found</td></tr>";
        }
        ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <nav aria-label="Books pagination" class="mt-3">
    <ul class="pagination justify-content-center">
      <li class="page-item <?= $current_page == 1 ? 'disabled' : '' ?>">
        <a class="page-link" href="?page=<?= $current_page - 1 ?><?= $edit_id ? "&edit=$edit_id" : "" ?>">Previous</a>
      </li>
      <?php
      $start_page = max(1, $current_page - 2);
      $end_page = min($total_pages, $current_page + 2);
      
      if ($start_page > 1) {
        echo "<li class='page-item'><a class='page-link' href='?page=1" . ($edit_id ? "&edit=$edit_id" : "") . "'>1</a></li>";
        if ($start_page > 2) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
      }
      
      for ($i = $start_page; $i <= $end_page; $i++) {
        $active = $i == $current_page ? 'active' : '';
        echo "<li class='page-item $active'><a class='page-link' href='?page=$i" . ($edit_id ? "&edit=$edit_id" : "") . "'>$i</a></li>";
      }
      
      if ($end_page < $total_pages) {
        if ($end_page < $total_pages - 1) echo "<li class='page-item disabled'><span class='page-link'>...</span></li>";
        echo "<li class='page-item'><a class='page-link' href='?page=$total_pages" . ($edit_id ? "&edit=$edit_id" : "") . "'>$total_pages</a></li>";
      }
      ?>
      <li class="page-item <?= $current_page == $total_pages ? 'disabled' : '' ?>">
        <a class="page-link" href="?page=<?= $current_page + 1 ?><?= $edit_id ? "&edit=$edit_id" : "" ?>">Next</a>
      </li>
    </ul>
    <div class="text-center mt-2 text-muted small">
      Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> records
    </div>
  </nav>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- SEARCH FUNCTION -->
<script>
document.getElementById("searchInput").addEventListener("keyup", function() {
  let filter = this.value.toLowerCase();
  let rows = document.querySelectorAll("#booksTable tbody tr");
  rows.forEach(row => {
    let text = row.textContent.toLowerCase();
    row.style.display = text.includes(filter) ? "" : "none";
  });
});
</script>

<!-- MARK AS DAMAGED MODAL -->
<div class="modal fade" id="markDamagedModal" tabindex="-1" aria-labelledby="markDamagedModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="markDamagedModalLabel">
          <i class="bi bi-book-half"></i> Mark Book as Damaged
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form method="POST" id="markDamagedForm">
        <div class="modal-body">
          <input type="hidden" name="book_id" id="damagedBookId">
          
          <div class="mb-3">
            <label class="form-label"><strong>Book Title</strong></label>
            <input type="text" class="form-control" id="damagedBookTitle" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Author</strong></label>
            <input type="text" class="form-control" id="damagedBookAuthor" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>ISBN</strong></label>
            <input type="text" class="form-control" id="damagedBookIsbn" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Publisher</strong></label>
            <input type="text" class="form-control" id="damagedBookPublisher" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Year Published</strong></label>
            <input type="text" class="form-control" id="damagedBookYear" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Available Copies</strong></label>
            <input type="text" class="form-control" id="damagedBookAvailable" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Number of Damaged Copies <span class="text-danger">*</span></strong></label>
            <input type="number" class="form-control" name="damaged_copies" id="damagedCopiesInput" 
                   min="1" max="20" required>
            <small class="form-text text-muted">Maximum: <span id="maxDamagedCopies"></span> copies</small>
          </div>

          <div class="mb-3">
            <label class="form-label"><strong>Reason for Damage <span class="text-danger">*</span></strong></label>
            <textarea class="form-control" name="damage_reason" id="damageReasonInput" 
                      rows="3" maxlength="50" required 
                      placeholder="e.g., torn pages, water damage, missing pages, etc."></textarea>
            <small class="form-text text-muted">
              <span id="reasonCharCount">0</span> / 50 characters
            </small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="bi bi-x-circle"></i> Cancel
          </button>
          <button type="submit" name="mark_damaged" class="btn btn-warning">
            <i class="bi bi-book-half"></i> Mark as Damaged
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- SWEETALERT DELETE CONFIRMATION -->
<script>
document.querySelectorAll('.btn-delete').forEach(btn => {
  btn.addEventListener('click', function(e) {
    e.preventDefault();
    const url = this.getAttribute('href');

    Swal.fire({
      title: 'Are you sure?',
      text: "This book will be permanently deleted!",
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#d33',
      cancelButtonColor: '#3085d6',
      confirmButtonText: 'Yes, delete it!'
    }).then((result) => {
      if (result.isConfirmed) {
        window.location.href = url;
      }
    });
  });
});
</script>

<!-- MARK AS DAMAGED MODAL SCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function() {
  // Handle mark as damaged button click
  document.querySelectorAll('.markDamagedBtn').forEach(btn => {
    btn.addEventListener('click', function() {
      const bookId = this.getAttribute('data-book-id');
      const bookTitle = this.getAttribute('data-book-title');
      const bookAuthor = this.getAttribute('data-book-author');
      const bookIsbn = this.getAttribute('data-book-isbn');
      const bookPublisher = this.getAttribute('data-book-publisher');
      const bookYear = this.getAttribute('data-book-year');
      const availableCopies = this.getAttribute('data-available-copies');

      // Populate modal fields
      document.getElementById('damagedBookId').value = bookId;
      document.getElementById('damagedBookTitle').value = bookTitle;
      document.getElementById('damagedBookAuthor').value = bookAuthor;
      document.getElementById('damagedBookIsbn').value = bookIsbn;
      document.getElementById('damagedBookPublisher').value = bookPublisher;
      document.getElementById('damagedBookYear').value = bookYear;
      document.getElementById('damagedBookAvailable').value = availableCopies;
      document.getElementById('maxDamagedCopies').textContent = availableCopies;
      document.getElementById('damagedCopiesInput').max = availableCopies;
      document.getElementById('damagedCopiesInput').value = '';
      document.getElementById('damageReasonInput').value = '';
      document.getElementById('reasonCharCount').textContent = '0';
      document.getElementById('reasonCharCount').style.color = '#6c757d';

      // Show modal
      const modal = new bootstrap.Modal(document.getElementById('markDamagedModal'));
      modal.show();
    });
  });

  // Character counter for damage reason
  const damageReasonInput = document.getElementById('damageReasonInput');
  if (damageReasonInput) {
    damageReasonInput.addEventListener('input', function() {
      const length = this.value.length;
      document.getElementById('reasonCharCount').textContent = length;
      if (length >= 50) {
        document.getElementById('reasonCharCount').style.color = '#dc3545';
      } else {
        document.getElementById('reasonCharCount').style.color = '#6c757d';
      }
    });
  }

  // Validate damaged copies input
  const damagedCopiesInput = document.getElementById('damagedCopiesInput');
  if (damagedCopiesInput) {
    damagedCopiesInput.addEventListener('input', function() {
      const max = parseInt(this.max);
      const value = parseInt(this.value) || 0;
      if (value > max) {
        this.value = max;
        Swal.fire({
          icon: 'warning',
          title: 'Too Many Copies!',
          text: `You can only mark up to ${max} copies as damaged.`,
          confirmButtonColor: '#3085d6'
        });
      }
    });
  }
});
</script>

<!-- SWEETALERT POPUP MESSAGE -->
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
