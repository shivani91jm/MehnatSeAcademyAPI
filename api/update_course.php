<!--<?php-->
<!--include "db.php";-->

<!--header("Content-Type: application/json");-->

<!--$id = $_POST['id'] ?? null;-->

<!--if (!$id) {-->
<!--    echo json_encode(["error" => "ID required"]);-->
<!--    exit;-->
<!--}-->

// ================= DATA =================
<!--$category = $_POST['category'] ?? '';-->
<!--$title = $_POST['title'] ?? '';-->
<!--$short_description = $_POST['short_description'] ?? '';-->
<!--$full_description = $_POST['full_description'] ?? '';-->
<!--$teacher_name = $_POST['teacher_name'] ?? '';-->
<!--$last_updated = $_POST['last_updated'] ?? '';-->
<!--$review_start = $_POST['review_start'] ?? '';-->
<!--$price = $_POST['price'] ?? '';-->

// ================= IMAGE =================
<!--$imageName = "";-->

<!--if (!empty($_FILES['image']['name'])) {-->

<!--    $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);-->
<!--    $imageName = uniqid() . "." . $ext;-->

<!--    move_uploaded_file(-->
<!--        $_FILES['image']['tmp_name'],-->
<!--        "uploads/" . $imageName-->
<!--    );-->
<!--}-->

// ================= SQL =================
<!--if ($imageName != "") {-->

<!--    $sql = "UPDATE courses SET -->
<!--        category=?, title=?, short_description=?, full_description=?, -->
<!--        teacher_name=?, last_updated=?, review_start=?, price=?, image=? -->
<!--        WHERE id=?";-->

<!--    $stmt = $conn->prepare($sql);-->

<!--    $stmt->bind_param(-->
<!--        "sssssssssi",-->
<!--        $category,-->
<!--        $title,-->
<!--        $short_description,-->
<!--        $full_description,-->
<!--        $teacher_name,-->
<!--        $last_updated,-->
<!--        $review_start,-->
<!--        $price,-->
<!--        $imageName,-->
<!--        $id-->
<!--    );-->

<!--} else {-->

<!--    $sql = "UPDATE courses SET -->
<!--        category=?, title=?, short_description=?, full_description=?, -->
<!--        teacher_name=?, last_updated=?, review_start=?, price=? -->
<!--        WHERE id=?";-->

<!--    $stmt = $conn->prepare($sql);-->

<!--    $stmt->bind_param(-->
<!--        "ssssssssi",-->
<!--        $category,-->
<!--        $title,-->
<!--        $short_description,-->
<!--        $full_description,-->
<!--        $teacher_name,-->
<!--        $last_updated,-->
<!--        $review_start,-->
<!--        $price,-->
<!--        $id-->
<!--    );-->
<!--}-->

// ================= EXECUTE =================
<!--if ($stmt->execute()) {-->
<!--    echo json_encode([-->
<!--        "success" => true,-->
<!--        "message" => "Course updated successfully",-->
<!--        "image" => $imageName-->
<!--    ]);-->
<!--} else {-->
<!--    echo json_encode([-->
<!--        "error" => $stmt->error-->
<!--    ]);-->
<!--}-->
<!--?>-->
<?php
include "db.php";

header("Content-Type: application/json");

$id = $_POST['id'] ?? null;

if (!$id) {
    echo json_encode(["error" => "ID required"]);
    exit;
}

// ================= OLD DATA =================
$oldQuery = $conn->prepare("SELECT * FROM courses WHERE id=?");
$oldQuery->bind_param("i", $id);
$oldQuery->execute();
$oldResult = $oldQuery->get_result();
$oldData = $oldResult->fetch_assoc();

if (!$oldData) {
    echo json_encode(["error" => "Course not found"]);
    exit;
}

// ================= NEW DATA =================
$category = $_POST['category'] ?? $oldData['category'];
$title = $_POST['title'] ?? $oldData['title'];
$short_description = $_POST['short_description'] ?? $oldData['short_description'];
$full_description = $_POST['full_description'] ?? $oldData['full_description'];
$teacher_name = $_POST['teacher_name'] ?? $oldData['teacher_name'];
$last_updated = $_POST['last_updated'] ?? $oldData['last_updated'];
$review_start = $_POST['review_start'] ?? $oldData['review_start'];
$price = $_POST['price'] ?? $oldData['price'];

// ================= IMAGE =================
$imageName = $oldData['image'];

if (!empty($_FILES['image']['name'])) {

    // delete old image
    if (!empty($oldData['image']) && file_exists("uploads/" . $oldData['image'])) {
        unlink("uploads/" . $oldData['image']);
    }

    $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
    $imageName = uniqid() . "." . $ext;

    move_uploaded_file(
        $_FILES['image']['tmp_name'],
        "uploads/" . $imageName
    );
}

// ================= UPDATE =================
$sql = "UPDATE courses SET 
    category=?, title=?, short_description=?, full_description=?, 
    teacher_name=?, last_updated=?, review_start=?, price=?, image=? 
    WHERE id=?";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "sssssssssi",
    $category,
    $title,
    $short_description,
    $full_description,
    $teacher_name,
    $last_updated,
    $review_start,
    $price,
    $imageName,
    $id
);

// ================= EXECUTE =================
if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Course updated successfully"
    ]);
} else {
    echo json_encode([
        "error" => $stmt->error
    ]);
}
?>