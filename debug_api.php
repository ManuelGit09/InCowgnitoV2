<?php
// debug_api.php - Find out why APIs are failing
echo "<h2>API Connection Debug</h2>";

// 1. Check if PHP can execute shell commands
echo "<h3>1. Shell Execution Test</h3>";
echo "shell_exec enabled: " . (function_exists('shell_exec') ? 'YES' : 'NO') . "<br>";
echo "exec enabled: " . (function_exists('exec') ? 'YES' : 'NO') . "<br>";

// 2. Test Python directly
echo "<h3>2. Python Test</h3>";
$test_commands = [
    'python --version',
    'python3 --version',
    'which python',
    'which python3'
];

foreach ($test_commands as $cmd) {
    echo "Running: <code>$cmd</code><br>";
    $output = shell_exec($cmd . ' 2>&1');
    echo "Result: <strong>" . ($output ? trim($output) : 'NO OUTPUT') . "</strong><br><br>";
}

// 3. Test actual AI script
echo "<h3>3. AI Script Test</h3>";
$ai_script = 'ai/simple_analyzer.py';
if (file_exists($ai_script)) {
    echo "AI script exists: YES<br>";
    
    // Test with a simple image path
    $test_image = 'test/test_image.jpg';
    $command = "python3 " . escapeshellarg($ai_script) . " " . escapeshellarg($test_image) . " 2>&1";
    echo "Command: <code>$command</code><br>";
    
    $output = shell_exec($command);
    echo "Output: <pre>" . htmlspecialchars($output) . "</pre>";
} else {
    echo "AI script NOT FOUND at: $ai_script<br>";
}

// 4. Check permissions
echo "<h3>4. Permission Check</h3>";
$paths_to_check = [
    'ai/',
    'api/',
    'temp/',
    'ai/simple_analyzer.py'
];

foreach ($paths_to_check as $path) {
    if (file_exists($path)) {
        $perms = substr(sprintf('%o', fileperms($path)), -4);
        $owner = fileowner($path);
        echo "$path - Permissions: $perms - Owner: $owner<br>";
    }
}

// 5. Check PHP error log
echo "<h3>5. PHP Configuration</h3>";
echo "upload_max_filesize: " . ini_get('upload_max_filesize') . "<br>";
echo "post_max_size: " . ini_get('post_max_size') . "<br>";
echo "max_execution_time: " . ini_get('max_execution_time') . "<br>";
echo "error_log: " . ini_get('error_log') . "<br>";
?>