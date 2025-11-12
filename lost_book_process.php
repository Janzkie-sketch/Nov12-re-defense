<?php
session_start();
include "db.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 🧠 Sanitize inputs
    $record_id   = mysqli_real_escape_string($conn, $_POST['record_id']);
    $book_id     = mysqli_real_escape_string($conn, $_POST['book_id']);
    $copies_lost = mysqli_real_escape_string($conn, $_POST['lost_copies']);
    $remarks     = mysqli_real_escape_string($conn, $_POST['lost_remarks']);

    // ✅ Validate inputs
    if (empty($record_id) || empty($book_id) || empty($copies_lost) || $copies_lost <= 0) {
        echo "error";
        exit;
    }

    // 📚 Fetch borrower details (including borrower_id)
    $fetch = $conn->prepare("
        SELECT borrower_id, borrower_name, borrower_course, copies_borrowed 
        FROM borrow_records 
        WHERE id = ? AND actual_return_date IS NULL
    ");
    $fetch->bind_param("i", $record_id);
    $fetch->execute();
    $result = $fetch->get_result();

    if ($result->num_rows === 0) {
        echo "error_invalid";
        exit;
    }

    $data = $result->fetch_assoc();
    $borrower_id     = $data['borrower_id']; // ✅ Added
    $borrower_name   = $data['borrower_name'];
    $borrower_course = $data['borrower_course'];
    $copies_borrowed = (int)$data['copies_borrowed'];

    // ❗ Validate lost copies count
    if ($copies_lost > $copies_borrowed) {
        echo "error_invalid";
        exit;
    }

    // ✅ Start transaction
    $conn->begin_transaction();

    try {
        // 🧾 Update available copies (prevent negative)
        $updateBook = $conn->prepare("
            UPDATE books 
            SET available_copies = GREATEST(available_copies - ?, 0)
            WHERE id = ?
        ");
        $updateBook->bind_param("ii", $copies_lost, $book_id);
        $updateBook->execute();

        // 📝 Insert into lost_books (added borrower_id)
        $insertLost = $conn->prepare("
            INSERT INTO lost_books 
            (record_id, book_id, borrower_id, borrower_name, borrower_course, copies_lost, remarks, date_reported)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $insertLost->bind_param("iiissis", $record_id, $book_id, $borrower_id, $borrower_name, $borrower_course, $copies_lost, $remarks);
        $insertLost->execute();

        // 📘 Update borrow record
        if ($copies_lost == $copies_borrowed) {
            // All copies lost → close record
            $updateBorrow = $conn->prepare("UPDATE borrow_records SET actual_return_date = NOW() WHERE id = ?");
            $updateBorrow->bind_param("i", $record_id);
        } else {
            // Partial loss → reduce borrowed count
            $remaining = $copies_borrowed - $copies_lost;
            $updateBorrow = $conn->prepare("UPDATE borrow_records SET copies_borrowed = ? WHERE id = ?");
            $updateBorrow->bind_param("ii", $remaining, $record_id);
        }
        $updateBorrow->execute();

        // ✅ Commit
        $conn->commit();
        echo "success";

    } catch (Exception $e) {
        // ❌ Rollback on error
        $conn->rollback();
        echo "error";
    }

    exit;
}
?>
