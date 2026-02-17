<?php

// $servername = "srv945.hstgr.io";
// $username = "u831820240_freelance"; 
// $password = "Elc@150901";       
// $dbname = "u831820240_freelance"; 
$servername = "localhost";
$username = "root";
$password = "";       
$dbname = "freelancer";
$jwt_secret = "qwerty1234qwerty";
$jwt_algorithm = "HS256";
$jwt_expiry = (15*60); 

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
