<?php
session_start();
include "db.php";

// 🧠 Detect if this is an AJAX request (for live search)
if (isset($_POST['ajax'])) {
  $search = mysqli_real_escape_string($conn, $_POST['query']);
  $page = isset($_POST['page']) ? (int)$_POST['page'] : 1;
  $records_per_page = 10;
  $offset = ($page - 1) * $records_per_page;

  $today = date("Y-m-d");
  $base_query = "SELECT 
              br.id AS record_id, 
              br.book_id,
              br.borrower_id,
              br.borrower_name, 
              br.borrower_course, 
              br.copies_borrowed,
              br.date_borrowed, 
              br.expected_return_date,
              DATEDIFF('$today', br.expected_return_date) AS days_overdue,
              b.title, 
              b.author
            FROM borrow_records br
            JOIN books b ON br.book_id = b.id
            WHERE br.actual_return_date IS NULL";

  $count_query = "SELECT COUNT(*) AS total
            FROM borrow_records br
            JOIN books b ON br.book_id = b.id
            WHERE br.actual_return_date IS NULL";

  if (!empty($search)) {
    $search_condition = " AND (
                  b.title LIKE '%$search%' OR
                  b.author LIKE '%$search%' OR
                  br.borrower_name LIKE '%$search%' OR
                  br.borrower_course LIKE '%$search%' OR
                  br.borrower_id LIKE '%$search%' OR
                  br.date_borrowed LIKE '%$search%' OR
                  br.expected_return_date LIKE '%$search%'
                )";
    $base_query .= $search_condition;
    $count_query .= $search_condition;
  }

  // Get total count
  $total_result = mysqli_query($conn, $count_query);
  $total_records = mysqli_fetch_assoc($total_result)['total'];
  $total_pages = ceil($total_records / $records_per_page);

  // Get paginated results
  $query = $base_query . " ORDER BY br.date_borrowed DESC LIMIT $records_per_page OFFSET $offset";
  $result = mysqli_query($conn, $query);
  $counter = $offset + 1;
  $output = '';

  if (mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
      $days_overdue = $row['days_overdue'] ?? 0;
      $is_overdue = $days_overdue > 0;
      $row_class = $is_overdue ? "table-danger" : "";
      $overdue_badge = $is_overdue ? "<span class='badge bg-danger ms-2'>{$days_overdue} day" . ($days_overdue > 1 ? 's' : '') . " overdue</span>" : "";
      
      $output .= "
        <tr class='{$row_class}'>
          <td>{$counter}</td>
          <td>{$row['title']}</td>
          <td>{$row['author']}</td>
          <td>{$row['borrower_id']}</td>
          <td>{$row['borrower_name']}</td>
          <td>{$row['borrower_course']}</td>
          <td>{$row['copies_borrowed']}</td>
          <td>{$row['date_borrowed']}</td>
          <td>{$row['expected_return_date']}{$overdue_badge}</td>
          <td>
            <div class='d-flex justify-content-center gap-2'>
              <form action='return_process.php' method='POST' class='returnForm'>
                <input type='hidden' name='record_id' value='{$row['record_id']}'>
                <input type='hidden' name='book_id' value='{$row['book_id']}'>
                <input type='hidden' name='copies_borrowed' value='{$row['copies_borrowed']}'>
                <input type='hidden' name='return_book' value='1'>
                <button type='submit' class='btn btn-primary btn-sm'>Return</button>
              </form>

              <button 
                class='btn btn-danger btn-sm lostBookBtn'
                data-record_id='{$row['record_id']}'
                data-book_id='{$row['book_id']}'
                data-borrower_id='{$row['borrower_id']}'
                data-title=\"{$row['title']}\" 
                data-author=\"{$row['author']}\" 
                data-borrower=\"{$row['borrower_name']}\" 
                data-course=\"{$row['borrower_course']}\" 
                data-copies_borrowed=\"{$row['copies_borrowed']}\"
              >
                Lost Book
              </button>
            </div>
          </td>
        </tr>";
      $counter++;
    }
  } else {
    $output = "<tr><td colspan='10' class='text-center'>No matching records found.</td></tr>";
  }

  // Add pagination if needed
  if ($total_pages > 1) {
    $output .= "<tr><td colspan='10' class='text-center p-3'>
                  <nav aria-label='Return books pagination'>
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
  exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Return Books</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script> <!-- ✅ SweetAlert2 -->

  <style>
    body { 
      background: #f8f9fa; 
      font-family: 'Poppins', sans-serif; 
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
      color: #fff;
    }
    .table-danger {
      background-color: #ffe6e6 !important;
    }
    .table-danger:hover {
      background-color: #ffcccc !important;
    }
  </style>
</head>
<body>

<?php include "user_sidebar.php"; ?>

<div class="content"> 
  <h2 class="mb-4 title">Return Books</h2>

  <div class="d-flex search-bar">
    <input type="text" id="search" class="form-control me-2" placeholder="Search books...">
  </div>

  <table class="table table-bordered table-hover text-center align-middle book-table">
    <thead>
      <tr>
        <th>#</th>
        <th>Book Title</th>
        <th>Author</th>
        <th>Borrower ID</th>
        <th>Borrower Name</th>
        <th>Course</th>
        <th>Copies Borrowed</th>
        <th>Date Borrowed</th>
        <th>Expected Return</th>
        <th>Action</th>
      </tr>
    </thead>
    <tbody id="book-data">
      <tr><td colspan='10'>Loading data...</td></tr>
    </tbody>
  </table>
</div>

<!-- 📘 Lost Book Modal -->
<div class="modal fade" id="lostBookModal" tabindex="-1" aria-labelledby="lostBookModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header bg-danger text-white">
        <h5 class="modal-title" id="lostBookModalLabel">Report Lost Book</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="lostBookForm">
        <div class="modal-body">
          <div class="mb-2">
            <label>Borrower ID:</label>
            <input type="text" class="form-control" id="lost_borrower_id" name="lost_borrower_id" readonly>
          </div>
          <div class="mb-2">
            <label>Book Title:</label>
            <input type="text" class="form-control" id="lost_title" name="lost_title" readonly>
          </div>
          <div class="mb-2">
            <label>Author:</label>
            <input type="text" class="form-control" id="lost_author" name="lost_author" readonly>
          </div>
          <div class="mb-2">
            <label>Borrower:</label>
            <input type="text" class="form-control" id="lost_borrower" name="lost_borrower" readonly>
          </div>
          <div class="mb-2">
            <label>Course:</label>
            <input type="text" class="form-control" id="lost_course" name="lost_course" readonly>
          </div>
          <div class="mb-2">
            <label>Total Borrowed:</label>
            <input type="text" class="form-control" id="lost_total" name="lost_total" readonly>
          </div>
          <div class="mb-2">
            <label>Copies Lost:</label>
            <input type="number" class="form-control" id="lost_copies" name="lost_copies" min="1" required>
          </div>
          <div class="mb-2">
            <label>Remarks:</label>
            <textarea 
              class="form-control" 
              id="lost_remarks" 
              name="lost_remarks" 
              rows="3" 
              maxlength="50" 
              placeholder="e.g (misplaced, stolen, etc...)"
            ></textarea>
            <small id="remarks_counter" class="text-muted">0 / 50 characters</small>
          </div>
          <input type="hidden" id="lost_record_id" name="record_id">
          <input type="hidden" id="lost_book_id" name="book_id">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger">Submit Lost Book</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ✅ AJAX SCRIPT -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
$(document).ready(function(){
  let currentPage = 1;

  function loadData(query = '', page = 1) {
    currentPage = page;
    $.ajax({
      url: "return_books.php",
      method: "POST",
      data: { ajax: 1, query: query, page: page },
      success: function(data) {
        $("#book-data").html(data);
      }
    });
  }

  loadData('', 1); // initial load

  $("#search").on("keyup", function(){
    var searchTerm = $(this).val();
    loadData(searchTerm, 1);
  });

  // Pagination click handler
  $(document).on("click", ".pagination .page-link", function(e) {
    e.preventDefault();
    const page = $(this).data("page");
    if (page && page > 0) {
      loadData($("#search").val(), page);
    }
  });

  // ✅ Silent Return with Popup
  $(document).on("submit", ".returnForm", function(e){
    e.preventDefault();
    let form = $(this);
    $.ajax({
      url: form.attr('action'),
      method: "POST",
      data: form.serialize(),
      success: function(response) {
        if (response.trim() === "success") {
          Swal.fire({
            icon: "success",
            title: "Book Returned!",
            text: "The book has been successfully marked as returned.",
            showConfirmButton: false,
            timer: 1500
          });
          loadData();
        } else {
          Swal.fire({
            icon: "error",
            title: "Failed!",
            text: "Could not process the return."
          });
        }
      },
      error: function() {
        Swal.fire({
          icon: "error",
          title: "Server Error",
          text: "Server connection failed."
        });
      }
    });
  });

  // 📘 Handle Lost Book Button Click
  $(document).on("click", ".lostBookBtn", function(){
    const totalBorrowed = $(this).data("copies_borrowed");

    $("#lost_record_id").val($(this).data("record_id"));
    $("#lost_book_id").val($(this).data("book_id"));
    $("#lost_borrower_id").val($(this).data("borrower_id"));
    $("#lost_title").val($(this).data("title"));
    $("#lost_author").val($(this).data("author"));
    $("#lost_borrower").val($(this).data("borrower"));
    $("#lost_course").val($(this).data("course"));
    $("#lost_total").val(totalBorrowed);

    $("#lost_copies").val("");
    $("#lost_copies").attr("max", totalBorrowed);

    $("#lost_copies").on("input", function() {
      const entered = parseInt($(this).val());
      if (entered > totalBorrowed) {
        $(this).val(totalBorrowed);
        Swal.fire({
          icon: "warning",
          title: "Too Many Copies!",
          text: `You can only mark up to ${totalBorrowed} copies as lost.`
        });
      }
    });

    $("#lost_remarks").val("");
    $("#remarks_counter").text("0 / 50 characters");

    var lostModal = new bootstrap.Modal(document.getElementById('lostBookModal'));
    lostModal.show();
  });

  // ✍️ Remarks live character counter
  $("#lost_remarks").on("input", function() {
    const currentLength = $(this).val().length;
    $("#remarks_counter").text(`${currentLength} / 50 characters`);
    if (currentLength >= 50) {
      $("#remarks_counter").addClass("text-danger");
    } else {
      $("#remarks_counter").removeClass("text-danger");
    }
  });

  // 📤 Handle Lost Book Form Submission with SweetAlert2
  $("#lostBookForm").on("submit", function(e){
    e.preventDefault();

    $.ajax({
      url: "lost_book_process.php",
      method: "POST",
      data: $(this).serialize(),
      success: function(response){
        response = response.trim();

        if(response === "success"){
          Swal.fire({
            icon: "success",
            title: "Lost Book Recorded!",
            text: "The lost book has been successfully saved.",
            showConfirmButton: false,
            timer: 1800
          });

          var lostModalEl = document.getElementById('lostBookModal');
          var modalInstance = bootstrap.Modal.getInstance(lostModalEl);
          modalInstance.hide();
          loadData();

        } else if (response === "error_invalid") {
          Swal.fire({
            icon: "warning",
            title: "Invalid Data!",
            text: "Please check your inputs or lost copies amount."
          });
        } else {
          Swal.fire({
            icon: "error",
            title: "Error!",
            text: "Something went wrong while saving the lost book."
          });
        }
      },
      error: function(){
        Swal.fire({
          icon: "error",
          title: "Server Error",
          text: "There was a problem connecting to the server."
        });
      }
    });
  });
});
</script>
</body>
</html>
