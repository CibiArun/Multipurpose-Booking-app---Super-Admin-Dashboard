<?php
// Enable CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once 'config.php'; // DB connection

$method = $_SERVER['REQUEST_METHOD'];
$data = json_decode(file_get_contents("php://input"), true);

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            // Fetch a single profession by ID
            $id = $_GET['id'];
            $stmt = $conn->prepare("SELECT * FROM profession_master WHERE id = ? AND isDeleted = 0");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $profession = $result->fetch_assoc();

            if ($profession) {
                http_response_code(200);
                echo json_encode($profession);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "Profession not found"]);
            }
            $stmt->close();
        } else {
            // Fetch all professions
            $query = "SELECT * FROM profession_master WHERE isDeleted = 0";
            $result = $conn->query($query);

            if ($result->num_rows > 0) {
                $professions = [];
                while ($row = $result->fetch_assoc()) {
                    $professions[] = $row;
                }
                http_response_code(200);
                 echo json_encode(["success" => true, "data" => $professions]);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "No professions found"]);
            }
        }
        break;

    case 'POST':
        // Create a new profession
        if (!empty($data['profession_name'])) {
            $profession_name = $data['profession_name'];
            $isActive = isset($data['isActive']) ? $data['isActive'] : 1;
            $createdOn = date('Y-m-d H:i:s');

            $stmt = $conn->prepare("INSERT INTO profession_master (profession_name, isActive, createdOn) VALUES (?, ?, ?)");
            $stmt->bind_param("sis", $profession_name, $isActive, $createdOn);

            if ($stmt->execute()) {
                http_response_code(201);
                echo json_encode([
                    "message" => "Profession created successfully",
                    "id" => $stmt->insert_id
                ]);
            } else {
                http_response_code(400);
                echo json_encode(["message" => "Unable to create profession"]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Missing required field: profession_name"]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["message" => "Method not allowed"]);
        break;
}

// Close connection
$conn->close();
?>