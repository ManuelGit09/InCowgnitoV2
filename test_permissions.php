<?php
$dir = 'uploads/cows/';
echo "<h3>Checking $dir</h3>";
if (is_dir($dir)) {
    $files = scandir($dir);
    foreach ($files as $file) {
        if ($file != '.' && $file != '..') {
            $path = $dir . $file;
            echo "$file – " . (is_readable($path) ? '✅ readable' : '❌ not readable') . "<br>";
        }
    }
} else {
    echo "Directory not found!";
}
?>