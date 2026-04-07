<?php
// logout.php

// 1. Start the session so PHP knows WHICH session to destroy
session_start();

// 2. Unset all session variables
session_unset();

// 3. Completely destroy the session
session_destroy();

// 4. Redirect the user back to the landing page
header("Location: index.php");
exit; // Always exit after a header redirect
?>