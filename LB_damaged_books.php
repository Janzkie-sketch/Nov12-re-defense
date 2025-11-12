<?php
session_start();
include "db.php";

// ✅ GET EDIT DATA (AJAX)
if (isset($_GET['action']) && $_GET['action'] == 'get_edit') {
  $edit_id = intval($_GET['id']);
  $stmt = $conn->prepare("SELECT * FROM damage_books WHERE id = ?");
  $stmt->bind_param("i", $edit_id);
  $stmt->execute();
  $result = $stmt->get_result();
  $book = $result->fetch_assoc();
  
  if ($book) {
    header('Content-Type: application/json');
    echo json_encode($book);
  } else {
    echo json_encode(['error' => 'Book not found']);
  }
  exit();
}

// ✅ FETCH TABLE DATA (AJAX)
if (isset($_GET['action']) && $_GET['action'] == 'fetch') {
  $query = isset($_GET['query']) ? trim($_GET['query']) : '';
  $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
  $records_per_page = 10;
  $offset = ($page - 1) * $records_per_page;

  // Build base query
  $sql = "SELECT * FROM damage_books";
  $count_sql = "SELECT COUNT(*) AS total FROM damage_books";
  
  if (!empty($query)) {
    $where = " WHERE book_title LIKE ? OR author LIKE ? OR isbn LIKE ? OR publisher LIKE ?";
    $sql .= $where;
    $count_sql .= $where;
  }

  // Get total count
  if (!empty($query)) {
    $stmt = $conn->prepare($count_sql);
    $like = "%$query%";
    $stmt->bind_param("ssss", $like, $like, $like, $like);
    $stmt->execute();
    $total_result = $stmt->get_result();
  } else {
    $total_result = $conn->query($count_sql);
  }
  $total_records = $total_result->fetch_assoc()['total'];
  $total_pages = ceil($total_records / $records_per_page);

  // Get paginated results
  $sql .= " ORDER BY id DESC LIMIT $records_per_page OFFSET $offset";
  
  if (!empty($query)) {
    $stmt = $conn->prepare($sql);
    $like = "%$query%";
    $stmt->bind_param("ssss", $like, $like, $like, $like);
    $stmt->execute();
    $result = $stmt->get_result();
  } else {
    $result = $conn->query($sql);
  }

  echo '<table class="damaged-table">
          <thead>
            <tr>
              <th>Book Title</th>
              <th>Author</th>
              <th>ISBN</th>
              <th>Publisher</th>
              <th>Year Published</th>
              <th>Copies</th>
              <th>Issue Details</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>';
  if ($result && $result->num_rows > 0) {
    while ($book = $result->fetch_assoc()) {
      echo '<tr>
              <td>'.htmlspecialchars($book['book_title']).'</td>
              <td>'.htmlspecialchars($book['author']).'</td>
              <td>'.htmlspecialchars($book['isbn']).'</td>
              <td>'.htmlspecialchars($book['publisher']).'</td>
              <td>'.htmlspecialchars($book['year_published']).'</td>
              <td>'.htmlspecialchars($book['available_copies']).'</td>
              <td><button class="btn btn-outline-primary btn-sm btn-view-issue" data-issue="'.htmlspecialchars($book['book_issue'], ENT_QUOTES).'">View</button></td>
              <td>
                <button class="btn-edit" data-id="'.$book['id'].'"><i class="bi bi-pencil-square"></i></button>
                <button class="btn-delete" data-id="'.$book['id'].'"><i class="bi bi-trash"></i></button>
              </td>
            </tr>';
    }
  } else {
    echo '<tr><td colspan="8" style="text-align:center;">No damaged books found</td></tr>';
  }
  echo '</tbody></table>';

  // Pagination controls
  if ($total_pages > 1) {
    echo '<nav aria-label="Damaged books pagination" class="mt-3">
            <ul class="pagination justify-content-center pagination-sm">';
    
    // Previous button
    echo '<li class="page-item '.($page == 1 ? 'disabled' : '').'">
            <a class="page-link" href="#" data-page="'.($page - 1).'">Previous</a>
          </li>';
    
    // Page numbers
    $start_page = max(1, $page - 2);
    $end_page = min($total_pages, $page + 2);
    
    if ($start_page > 1) {
      echo '<li class="page-item"><a class="page-link" href="#" data-page="1">1</a></li>';
      if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
    }
    
    for ($i = $start_page; $i <= $end_page; $i++) {
      $active = $i == $page ? 'active' : '';
      echo '<li class="page-item '.$active.'"><a class="page-link" href="#" data-page="'.$i.'">'.$i.'</a></li>';
    }
    
    if ($end_page < $total_pages) {
      if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
      echo '<li class="page-item"><a class="page-link" href="#" data-page="'.$total_pages.'">'.$total_pages.'</a></li>';
    }
    
    // Next button
    echo '<li class="page-item '.($page == $total_pages ? 'disabled' : '').'">
            <a class="page-link" href="#" data-page="'.($page + 1).'">Next</a>
          </li>';
    
    echo '</ul>
          <div class="text-center mt-2 text-muted small">
            Showing '.($offset + 1).' to '.min($offset + $records_per_page, $total_records).' of '.$total_records.' records
          </div>
          </nav>';
  }
  
  exit();
}

// ✅ DELETE
if (isset($_GET['delete'])) {
  $delete_id = intval($_GET['delete']);
  $stmt = $conn->prepare("DELETE FROM damage_books WHERE id = ?");
  $stmt->bind_param("i", $delete_id);
  $stmt->execute();
  echo "deleted";
  exit();
}

// ✅ ADD or UPDATE RECORD
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  $id = $_POST['id'];
  $title = trim($_POST['title']);
  $author = trim($_POST['author']);
  $isbn = trim($_POST['isbn']);
  $publisher = trim($_POST['publisher']);
  $copies = intval($_POST['copies']);
  $issue = trim($_POST['issue']);
  $year = !empty($_POST['year']) ? $_POST['year'] : NULL;

  // ✅ Backend Validation
  $current_date = date('Y-m-d');
  if (!empty($year) && $year > $current_date) {
    echo "invalid_year";
    exit();
  }
  if ($copies > 20) {
    echo "too_many_copies";
    exit();
  }

  // ❌ Check issue length (max 50 chars)
  if (strlen($issue) > 50) {
    echo "issue_too_long";
    exit();
  }

  // ❌ Check duplicate title
  if (!empty($id)) {
    $checkTitle = $conn->prepare("SELECT id FROM damage_books WHERE book_title = ? AND id != ?");
    $checkTitle->bind_param("si", $title, $id);
  } else {
    $checkTitle = $conn->prepare("SELECT id FROM damage_books WHERE book_title = ?");
    $checkTitle->bind_param("s", $title);
  }
  $checkTitle->execute();
  $checkTitleResult = $checkTitle->get_result();
  if ($checkTitleResult->num_rows > 0) {
    echo "title_exists";
    exit();
  }
  $checkTitle->close();

  // ✅ Check unique ISBN
  if (!empty($id)) {
    $check = $conn->prepare("SELECT id FROM damage_books WHERE isbn = ? AND id != ?");
    $check->bind_param("si", $isbn, $id);
  } else {
    $check = $conn->prepare("SELECT id FROM damage_books WHERE isbn = ?");
    $check->bind_param("s", $isbn);
  }
  $check->execute();
  $checkResult = $check->get_result();
  if ($checkResult->num_rows > 0) {
    echo "isbn_exists";
    exit();
  }
  $check->close();

  // ✅ Continue saving
  if (!empty($id)) {
    $stmt = $conn->prepare("UPDATE damage_books 
                            SET book_title=?, author=?, isbn=?, publisher=?, year_published=?, available_copies=?, book_issue=?
                            WHERE id=?");
    $stmt->bind_param("sssssssi", $title, $author, $isbn, $publisher, $year, $copies, $issue, $id);
    $stmt->execute();
    echo "updated";
  } else {
    $stmt = $conn->prepare("INSERT INTO damage_books (book_title, author, isbn, publisher, year_published, available_copies, book_issue)
                            VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssis", $title, $author, $isbn, $publisher, $year, $copies, $issue);
    $stmt->execute();
    echo "saved";
  }
  exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Damaged Books</title>
  <link rel="stylesheet" href="css/damaged_books.css">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <style>

    body {
      font-family: "Poppins", sans-serif;
      margin: 0;
      background: #f8f9fa;
      display: flex;
    }
    .modal-header.bg-primary {
      background-color: #0d6efd !important;
    }
    .form-label {
      font-weight: 600;
      margin-bottom: 5px;
    }
    #charCount {
      color: #6c757d;
    }
  </style>
</head>
<body>

<?php include('user_sidebar.php'); ?>

<div class="main-content">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-exclamation-triangle-fill"></i> Damaged Books</h2>
  </div>

  <div class="search-bar">
    <input type="text" id="search" placeholder="Search by title, author, ISBN, or publisher...">
    <button type="button"><i class="bi bi-search"></i></button>
  </div>

  <h3>List of Damaged Books</h3>
  <div id="bookTable"></div>
</div>

<!-- ✅ ISSUE DETAILS MODAL -->
<div class="modal fade" id="issueModal" tabindex="-1" aria-labelledby="issueModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="issueModalLabel"><i class="bi bi-journal-text me-2"></i>Issue Details</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p id="issueModalContent" class="mb-0 text-secondary"></p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- ✅ MODAL FOR ADD/EDIT DAMAGED BOOK -->
<div class="modal fade" id="damagedBookModal" tabindex="-1" aria-labelledby="damagedBookModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="damagedBookModalLabel">
          <i class="bi bi-exclamation-triangle-fill"></i> 
          <span id="modalTitle">Add Damaged Book</span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="bookForm" method="POST">
        <div class="modal-body">
          <input type="hidden" name="id" id="bookId" value="">

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Book Title <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="title" id="bookTitle" maxlength="100" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Author <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="author" id="bookAuthor" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">ISBN <span class="text-danger">*</span></label>
              <input type="number" class="form-control" name="isbn" id="bookIsbn" placeholder="Enter 5-digit ISBN" required>
              <small class="form-text text-muted">5 digits only</small>
            </div>

            <div class="col-md-6">
              <label class="form-label">Publisher <span class="text-danger">*</span></label>
              <input type="text" class="form-control" name="publisher" id="bookPublisher" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Year Published <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="year" id="bookYear" max="<?= date('Y-m-d'); ?>" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Available Copies (max 20) <span class="text-danger">*</span></label>
              <input type="number" class="form-control" name="copies" id="bookCopies" max="20" min="1" required>
            </div>

            <div class="col-md-12">
              <label class="form-label">Book Issue (max 50 chars) <span class="text-danger">*</span></label>
              <textarea class="form-control" name="issue" id="bookIssue" rows="3" maxlength="50" required></textarea>
              <small class="form-text text-muted">
                <span id="charCount">0</span> / 50 characters
              </small>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
            <i class="bi bi-x-circle"></i> Cancel
          </button>
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save"></i> <span id="submitBtnText">Save Record</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
  // ✅ Limit ISBN to 5 digits
  $("#bookIsbn").on("input", function() {
    this.value = this.value.replace(/\D/g, "");
    if (this.value.length > 5) this.value = this.value.slice(0, 5);
  });

  // ✅ Character counter for issue field
  $("#bookIssue").on("input", function() {
    const length = $(this).val().length;
    $("#charCount").text(length);
    if (length >= 50) {
      $("#charCount").css("color", "#dc3545");
    } else {
      $("#charCount").css("color", "#6c757d");
    }
  });

  let currentPage = 1;

  // ✅ Load all books
  function loadBooks(query = "", page = 1) {
    currentPage = page;
    $.get("damaged_books.php", { action: "fetch", query: query, page: page }, function(data) {
      $("#bookTable").html(data);
    });
  }

  $("#search").on("keyup", function() {
    loadBooks($(this).val(), 1);
  });

  // Pagination click handler
  $(document).on("click", ".pagination .page-link", function(e) {
    e.preventDefault();
    const page = $(this).data("page");
    if (page && page > 0) {
      loadBooks($("#search").val(), page);
    }
  });

  // ✅ Reset modal when opening for add
  $("#addBookBtn").on("click", function() {
    resetModal();
    $("#modalTitle").text("Add Damaged Book");
    $("#submitBtnText").text("Save Record");
  });

  // ✅ Reset modal function
  function resetModal() {
    $("#bookForm")[0].reset();
    $("#bookId").val("");
    $("#charCount").text("0").css("color", "#6c757d");
    $("#bookYear").val(new Date().toISOString().split('T')[0]);
  }

  // ✅ Load edit data into modal
  function loadEditData(id) {
    $.get("damaged_books.php", { action: "get_edit", id: id }, function(response) {
      if (response) {
        try {
          const book = typeof response === 'string' ? JSON.parse(response) : response;
          if (book.error) {
            Swal.fire({
              icon: "error",
              title: "Error!",
              text: book.error,
              confirmButtonColor: "#d33",
            });
            return;
          }
          
          $("#bookId").val(book.id);
          $("#bookTitle").val(book.book_title);
          $("#bookAuthor").val(book.author);
          $("#bookIsbn").val(book.isbn);
          $("#bookPublisher").val(book.publisher);
          $("#bookYear").val(book.year_published);
          $("#bookCopies").val(book.available_copies);
          $("#bookIssue").val(book.book_issue);
          $("#charCount").text(book.book_issue ? book.book_issue.length : 0);
          $("#modalTitle").text("Edit Damaged Book");
          $("#submitBtnText").text("Update Record");
          
          const modal = new bootstrap.Modal(document.getElementById('damagedBookModal'));
          modal.show();
        } catch (e) {
          console.error("Error parsing response:", e);
          Swal.fire({
            icon: "error",
            title: "Error!",
            text: "Failed to load book data.",
            confirmButtonColor: "#d33",
          });
        }
      }
    });
  }

  $(document).ready(function() {
    loadBooks("", 1);

    // ✅ View issue details
    $(document).on("click", ".btn-view-issue", function() {
      const issue = $(this).data("issue");
      const content = issue && issue.trim() !== "" ? issue : "No issue recorded.";
      $("#issueModalContent").text(content);
      const modal = new bootstrap.Modal(document.getElementById('issueModal'));
      modal.show();
    });

    // ✅ Add/Edit record
    $("#bookForm").on("submit", function(e) {
      e.preventDefault();

      // ✅ Frontend validation
      const yearInput = new Date($("#bookYear").val());
      const today = new Date();
      const copiesInput = parseInt($("#bookCopies").val());

      if (yearInput > today) {
        Swal.fire({
          icon: "error",
          title: "Invalid Year!",
          text: "Year published cannot be in the future.",
          confirmButtonColor: "#d33",
        });
        return;
      }

      if (copiesInput > 20) {
        Swal.fire({
          icon: "error",
          title: "Too Many Copies!",
          text: "Available copies cannot exceed 20.",
          confirmButtonColor: "#d33",
        });
        return;
      }

      $.ajax({
        url: "damaged_books.php",
        type: "POST",
        data: new FormData(this),
        contentType: false,
        processData: false,
        success: function(response) {
          if (response.trim() === "invalid_year") {
            Swal.fire({
              icon: "error",
              title: "Invalid Year!",
              text: "Year published cannot be later than today.",
              confirmButtonColor: "#d33",
            });
            return;
          }
          if (response.trim() === "too_many_copies") {
            Swal.fire({
              icon: "error",
              title: "Too Many Copies!",
              text: "Available copies cannot exceed 20.",
              confirmButtonColor: "#d33",
            });
            return;
          }
          if (response.trim() === "title_exists") {
            Swal.fire({
              icon: "error",
              title: "Duplicate Title!",
              text: "A book with this title already exists.",
              confirmButtonColor: "#d33",
            });
            return;
          }
          if (response.trim() === "issue_too_long") {
            Swal.fire({
              icon: "error",
              title: "Too Long!",
              text: "Book issue cannot exceed 50 characters.",
              confirmButtonColor: "#d33",
            });
            return;
          }
          if (response.trim() === "isbn_exists") {
            Swal.fire({
              icon: "error",
              title: "Duplicate ISBN!",
              text: "This ISBN already exists.",
              confirmButtonColor: "#d33",
            });
            return;
          }

          loadBooks();
          let msg = "Record saved successfully!";
          if (response.trim() === "updated") msg = "Record updated successfully!";
          
          Swal.fire({
            icon: "success",
            title: "Success!",
            text: msg,
            timer: 1500,
            showConfirmButton: false
          }).then(() => {
            const modal = bootstrap.Modal.getInstance(document.getElementById('damagedBookModal'));
            modal.hide();
            resetModal();
          });
        }
      });
    });

    // ✅ Delete confirmation
    $(document).on("click", ".btn-delete", function() {
      const id = $(this).data("id");
      Swal.fire({
        title: "Are you sure?",
        text: "This record will be deleted!",
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
        confirmButtonText: "Yes, delete it!"
      }).then((result) => {
        if (result.isConfirmed) {
          $.get("damaged_books.php", { delete: id }, function(response) {
            if (response.trim() === "deleted") {
              loadBooks();
              Swal.fire({
                icon: "success",
                title: "Deleted!",
                text: "The record has been deleted.",
                timer: 1500,
                showConfirmButton: false
              });
            }
          });
        }
      });
    });

    // ✅ Edit - load data into modal
    $(document).on("click", ".btn-edit", function() {
      const id = $(this).data("id");
      loadEditData(id);
    });
  });
</script>

</body>
</html>
