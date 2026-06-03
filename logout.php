<?php
require_once "db.php";

// Unset all session variables
$_SESSION = [];

// Destroy session
session_destroy();

// Prevent back-button access after logout
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

// Redirect to login
header("Location: login.php");
exit();
