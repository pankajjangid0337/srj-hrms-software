<?php
// Agar form submit hua to database me save karo
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $servername = "localhost";
    $username = "root";   // apna MySQL username
    $password = "";       // apna MySQL password
    $dbname = "hrms";     // tumhari DB ka naam

    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    // File Upload Handling
    $attachmentPath = "";
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
        $targetDir = "uploads/";
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        $fileName = time() . "_" . basename($_FILES["attachment"]["name"]);
        $targetFile = $targetDir . $fileName;

        if (move_uploaded_file($_FILES["attachment"]["tmp_name"], $targetFile)) {
            $attachmentPath = $targetFile;
        }
    }

    // Form Data
    $emp_id = 1; // Filhal static, baad me login session se fetch karna
    $category = $_POST['category'];
    $subject  = $_POST['subject'];
    $details  = $_POST['details'];
    $urgency  = $_POST['urgency'];

    $sql = "INSERT INTO complaints (emp_id, category, subject, details, urgency, attachment) 
            VALUES ('$emp_id', '$category', '$subject', '$details', '$urgency', '$attachmentPath')";

    if ($conn->query($sql) === TRUE) {
        $message = "Complaint Submitted Successfully!";
    } else {
        $message = "Error: " . $conn->error;
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Raise a Complaint</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 flex items-center justify-center min-h-screen">
  <div class="bg-white p-8 rounded-lg shadow-lg w-full max-w-lg">
    <h1 class="text-2xl font-bold mb-6 text-center">Raise a Complaint</h1>

    <!-- Success/Error Message -->
    <?php if (!empty($message)) { ?>
      <p class="mb-4 text-center text-green-600 font-medium"><?php echo $message; ?></p>
    <?php } ?>

    <form method="POST" enctype="multipart/form-data" class="space-y-4">
      <div>
        <label class="block font-medium">Category</label>
        <select name="category" class="w-full border rounded-lg p-2" required>
          <option value="">Select a category</option>
          <option>HR</option>
          <option>IT Support</option>
          <option>Leave / Attendance</option>
          <option>Facilities</option>
          <option>Other</option>
        </select>
      </div>

      <div>
        <label class="block font-medium">Subject</label>
        <input type="text" name="subject" class="w-full border rounded-lg p-2" required>
      </div>

      <div>
        <label class="block font-medium">Complaint Details</label>
        <textarea name="details" rows="4" class="w-full border rounded-lg p-2" required></textarea>
      </div>

      <div>
        <label class="block font-medium">Urgency</label>
        <select name="urgency" class="w-full border rounded-lg p-2">
          <option value="low">Low</option>
          <option value="medium">Medium</option>
          <option value="high">High</option>
        </select>
      </div>

      <div>
        <label class="block font-medium">Attachment (optional)</label>
        <input type="file" name="attachment" class="w-full">
      </div>

      <button type="submit" class="w-full bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700">
        Submit Complaint
      </button>
    </form>
  </div>
</body>
</html>
