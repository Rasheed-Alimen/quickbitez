<?php
session_start();
session_unset();      // remove session variables
session_destroy();    // destroy session fully

header("Location: index.php");
exit;
