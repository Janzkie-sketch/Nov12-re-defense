<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Library Management Dashboard</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="css/user_dashboard.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <style>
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
  </style>
</head>
<body>

  <!-- Sidebar -->
  <div class="sidebar">
    <?php include "user_sidebar.php"; ?>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <?php 
    include "db.php"; // ✅ Connect to your DB (library_db)

    // ===== GET STATS FROM DATABASE =====

    // Total Books
    $totalBooksQuery = $conn->query("SELECT COUNT(*) AS total FROM books");
    $totalBooks = $totalBooksQuery->fetch_assoc()['total'] ?? 0;

    // Returned Books (books that have actual_return_date NOT NULL)
    $returnedBooksQuery = $conn->query("SELECT COUNT(*) AS returned FROM borrow_records WHERE actual_return_date IS NOT NULL");
    $returnedBooks = $returnedBooksQuery->fetch_assoc()['returned'] ?? 0;

    // Available Books (sum of available_copies)
    $availableBooksQuery = $conn->query("SELECT COUNT(*) AS available FROM books");
    $availableBooks = $availableBooksQuery->fetch_assoc()['available'] ?? 0;

    // Borrowed Books (books not yet returned)
    $borrowedBooksQuery = $conn->query("SELECT COUNT(*) AS borrowed FROM borrow_records WHERE actual_return_date IS NULL");
    $borrowedBooks = $borrowedBooksQuery->fetch_assoc()['borrowed'] ?? 0;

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

    <section class="dashboard-container">
      <div class="dashboard-header">
        <h1>Library Dashboard</h1>
        <p>Overview of library activities and book records</p>
      </div>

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

      <!-- STATS CARDS -->
      <div class="stats-cards">
        <div class="card">
          <h2><i class="bi bi-book"></i> Total Books</h2>
          <p id="totalBooks"><?php echo $totalBooks; ?></p>
        </div>
        <div class="card">
          <h2><i class="bi bi-check-circle"></i> Returned Books</h2>
          <p id="returnedBooks"><?php echo $returnedBooks; ?></p>
        </div>
        <div class="card">
          <h2><i class="bi bi-clock-history"></i> Borrowed Books</h2>
          <p id="borrowedBooks"><?php echo $borrowedBooks; ?></p>
        </div>
        <div class="card">
          <h2><i class="bi bi-collection"></i> Books Available</h2>
          <p id="availableBooks"><?php echo $availableBooks; ?></p>
        </div>
        <?php if ($overdue_count > 0): ?>
        <div class="card" style="border: 2px solid #ff6b6b;">
          <h2><i class="bi bi-exclamation-triangle-fill"></i> Overdue Books</h2>
          <p id="overdueBooks" style="color: #ff6b6b; font-weight: bold;"><?php echo $overdue_count; ?></p>
        </div>
        <?php endif; ?>
      </div>

      <!-- BAR CHART -->
      <div class="chart-container">
        <canvas id="booksChart"></canvas>
      </div>
    </section>
  </div>

<script>
  const totalBooks = <?php echo $totalBooks; ?>;
  const returnedBooks = <?php echo $returnedBooks; ?>;
  const borrowedBooks = <?php echo $borrowedBooks; ?>;
  const availableBooks = <?php echo $availableBooks; ?>;

  const ctx = document.getElementById('booksChart').getContext('2d');
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: ['Total Books', 'Returned Books', 'Borrowed Books', 'Available Books'],
      datasets: [{
        label: 'Library Statistics',
        data: [totalBooks, returnedBooks, borrowedBooks, availableBooks],
        backgroundColor: ['#4ecdc4','#1a535c','#ff6b6b','#ffe66d'],
        borderRadius: 5
      }]
    },
    options: {
      responsive: true,
      plugins: {
        legend: { display: false },
        title: { display: true, text: 'Book Distribution Overview', font: { size: 18 } },
        tooltip: {
          callbacks: {
            label: context => `${context.label}: ${context.parsed.y} books`
          }
        }
      },
      scales: {
        y: { beginAtZero: true, ticks: { color: '#333' } },
        x: { ticks: { color: '#333' } }
      }
    }
  });
</script>

</body>
</html>
