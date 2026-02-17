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
            // Fetch a single domain by ID
            $id = $_GET['id'];
            $stmt = $conn->prepare("SELECT * FROM domain_master WHERE id = ? AND isDeleted = 0");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $domain = $result->fetch_assoc();

            if ($domain) {
                http_response_code(200);
                echo json_encode($domain);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "Domain not found"]);
            }
            $stmt->close();
        } else {
            // Fetch all domains
            $query = "SELECT * FROM domain_master WHERE isDeleted = 0";
            $result = $conn->query($query);

            if ($result->num_rows > 0) {
                $domains = [];
                while ($row = $result->fetch_assoc()) {
                    $domains[] = $row;
                }
                http_response_code(200);
                echo json_encode(["success" => true, "data" => $domains]);
            } else {
                http_response_code(404);
                echo json_encode(["message" => "No domains found"]);
            }
        }
        break;

    case 'POST':
        // Create a new domain
        if (!empty($data['domain_name'])) {
            $domain_name = $data['domain_name'];
            $isActive = isset($data['isActive']) ? $data['isActive'] : 1;
            $createdOn = date('Y-m-d H:i:s');

            $stmt = $conn->prepare("INSERT INTO domain_master (domain_name, isActive, createdOn) VALUES (?, ?, ?)");
            $stmt->bind_param("sis", $domain_name, $isActive, $createdOn);

            if ($stmt->execute()) {
                http_response_code(201);
                echo json_encode([
                    "message" => "Domain created successfully",
                    "id" => $stmt->insert_id
                ]);
            } else {
                http_response_code(400);
                echo json_encode(["message" => "Unable to create domain"]);
            }
            $stmt->close();
        } else {
            http_response_code(400);
            echo json_encode(["message" => "Missing required field: domain_name"]);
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