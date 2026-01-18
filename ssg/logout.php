<?php
/**
 * SSG Admin Logout Script
 * Destroys session and redirects to login page
 */

session_start();

// Unset all session variables
$_SESSION = array();

// Destroy the session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Destroy the session
session_destroy();

// Redirect to login page (go up one directory to root)
header("Location: ../login.php");
exit();
?>

