<?php

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';

try {

    DB::conn();

    echo "<h1>Mapale Secondary School Management System</h1>";
    echo "<h3 style='color:green;'>Database Connected Successfully!</h3>";

} catch (Exception $e) {

    echo "<h3 style='color:red;'>Connection Failed</h3>";
    echo $e->getMessage();

}
?>