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

require_once 'config.php';

$method = $_SERVER['REQUEST_METHOD'];
$data = json_decode(file_get_contents("php://input"), true);

switch ($method) {
    case 'GET':
        if (isset($_GET['id'])) {
            // Fetch a single skill by ID
            $id = $_GET['id'];
            $stmt = $conn->prepare("SELECT * FROM skill_master WHERE id = ? AND isDeleted = 0");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $skill = $result->fetch_assoc(); // MySQLi fetch_assoc()

            if ($skill) {
                http_response_code(200);
                echo json_encode($skill);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "Skill not found"]);
            }
            $stmt->close();
        } else {
            // Fetch all skills
            $query = "SELECT * FROM skill_master WHERE isDeleted = 0";
            $result = $conn->query($query);

            if ($result->num_rows > 0) {
                $skills = [];
                while ($row = $result->fetch_assoc()) {
                    $skills[] = $row;
                }
                http_response_code(200);
                echo json_encode(["success" => true, "data" => $skills]);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "No skills found"]);
            }
        }
        break;

    case 'POST':
        // Create a new skill
        if (!empty($data['skill_name'])) {
            $skill_name = $data['skill_name'];
            $isActive = isset($data['isActive']) ? $data['isActive'] : 1;
            $createdOn = date('Y-m-d H:i:s');

            $stmt = $conn->prepare("INSERT INTO skill_master (skill_name, isActive, createdOn) VALUES (?, ?, ?)");
            $stmt->bind_param("sis", $skill_name, $isActive, $createdOn);

            if ($stmt->execute()) {
                http_response_code(201);
                echo json_encode([
                    "message" => "Skill created successfully",
                    "id" => $stmt->insert_id // MySQLi insert_id
                ]);
            } else {
                http_response_code(400);
                echo json_encode(["message" => "Unable to create skill"]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Missing required field: skill_name"]);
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