<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");

include "config.php"; // Your DB connection

try {
    // Fetch active, non-deleted job posters
    $query = "
        SELECT 
            id, 
            Jobposter_guid, 
           companyName
        FROM 
            jobposter_crud 
       
        ORDER BY companyName ASC
    ";

    $result = $conn->query($query);
    $jobposters = [];

    while ($row = $result->fetch_assoc()) {
        $jobposters[] = [
            'id' => $row['id'],
            'guid' => $row['Jobposter_guid'],
            'name' => $row['companyName']
        ];
    }

    echo json_encode([
        'success' => true,
        'data' => $jobposters
    ]);

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => "Error: " . $e->getMessage()
    ]);
}
?>
