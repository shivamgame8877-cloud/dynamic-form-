<?php
// index.php (single merged file)

// Database connection
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "dynamic_form";

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// State handling
$page = "start"; // default page

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['fields'])) {
        // Step 1 -> Step 2 (generate form)
        $fields = explode(",", $_POST['fields']);
        $page = "generate";
    } elseif (isset($_POST['__generated_form'])) {
        // Step 2 -> Step 3 (validate & save)
        $page = "validate";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dynamic Form Builder</title>
    <style>
        body {
            margin: 0;
            height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(270deg, #ff6b6b, #f7d794, #1dd1a1, #54a0ff, #5f27cd);
            background-size: 1000% 1000%;
            animation: gradientBG 20s ease infinite;
        }
        @keyframes gradientBG {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        .form-container {
            background: rgba(255, 255, 255, 0.15);
            padding: 40px;
            border-radius: 20px;
            backdrop-filter: blur(10px);
            box-shadow: 0 8px 32px rgba(0,0,0,0.2);
            text-align: center;
            color: #fff;
            width: 400px;
            transition: transform 0.3s ease;
        }
        .form-container:hover { transform: scale(1.05); }
        h2 { margin-bottom: 20px; font-size: 26px; letter-spacing: 1px; }
        label { font-size: 16px; display: block; margin-bottom: 10px; text-align:left; }
        input[type="text"] {
            width: 90%; padding: 12px; border: none; border-radius: 8px;
            margin-bottom: 20px; outline: none; font-size: 15px;
        }
        button {
            padding: 12px 30px; font-size: 16px; font-weight: bold;
            border: none; border-radius: 30px; cursor: pointer;
            background: linear-gradient(90deg, #ff9ff3, #00d2d3, #ff6b6b);
            background-size: 300%; color: #fff;
            transition: background-position 0.5s, transform 0.2s;
        }
        button:hover { background-position: right; transform: translateY(-3px);
            box-shadow: 0 6px 15px rgba(0,0,0,0.3); }
        .bubble {
            position: absolute; bottom: -50px; background: rgba(255,255,255,0.3);
            border-radius: 50%; animation: rise 15s infinite ease-in;
        }
        @keyframes rise {
            0% { transform: translateY(0) scale(0.5); opacity: 0.3; }
            50% { opacity: 0.8; }
            100% { transform: translateY(-1200px) scale(1.2); opacity: 0; }
        }
        p { color:#fff; }
        a { color: #ff9ff3; }
    </style>
</head>
<body>
<div class="form-container">
<?php if ($page === "start"): ?>
    <h2>Create Dynamic Form</h2>
    <form method="post">
        <label>Enter Field Names (comma separated):</label>
        <input type="text" name="fields" placeholder="name,email,age" required>
        <button type="submit">Generate Form</button>
    </form>

<?php elseif ($page === "generate"): ?>
    <h2>Generated Form</h2>
    <form method="post">
        <?php foreach ($fields as $field): ?>
            <label><?php echo ucfirst(trim($field)); ?>:</label>
            <input type="text" name="<?php echo trim($field); ?>" required>
        <?php endforeach; ?>
        <input type="hidden" name="__generated_form" value="1">
        <button type="submit">Submit</button>
    </form>

<?php elseif ($page === "validate"): ?>
    <?php
    ini_set('display_errors', 1);
    error_reporting(E_ALL);

    $skip_keys = ['__generated_form'];
    $errors = [];
    $data = [];

    foreach ($_POST as $key => $val) {
        if (in_array($key, $skip_keys, true)) continue;
        if (is_array($val)) $val = implode(',', $val);
        $val = trim($val);
        if (!preg_match('/^[A-Za-z0-9_]+$/', $key)) {
            $errors[] = "Invalid field name '$key'.";
            continue;
        }
        if ($val === '') {
            $errors[] = ucfirst($key) . " is required.";
            continue;
        }
        if (stripos($key, 'email') !== false && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format for $key.";
        }
        if (preg_match('/^(age|phone|mobile|number)$/i', $key) && !is_numeric($val)) {
            $errors[] = ucfirst($key) . " must be numeric.";
        }
        $data[$key] = $val;
    }

    if (!empty($errors)) {
        echo "<h3 style='color:red;'>Errors:</h3>";
        foreach ($errors as $e) echo "<p style='color:red;'>• " . htmlspecialchars($e) . "</p>";
        echo "<p><a href='index.php'>Go back</a></p>";
    } elseif (!empty($data)) {
        $colsRes = $conn->query("SHOW COLUMNS FROM `responses`");
        if ($colsRes) {
            $existingCols = [];
            while ($r = $colsRes->fetch_assoc()) $existingCols[] = $r['Field'];
            $missing = array_diff(array_keys($data), $existingCols);
            if (!empty($missing)) {
                echo "<h3 style='color:darkorange;'>Missing DB columns:</h3>";
                echo "<p>The table <code>responses</code> is missing these columns: <b>" . implode(', ', $missing) . "</b></p>";
                echo "<pre>ALTER TABLE `responses` ADD COLUMN `COLUMN_NAME` VARCHAR(255) NULL;</pre>";
                echo "<p><a href='index.php'>Go back</a></p>";
            } else {
                $columns = array_keys($data);
                $placeholders = implode(',', array_fill(0, count($columns), '?'));
                $colList = implode(', ', array_map(function($c){ return "`$c`"; }, $columns));
                $types = str_repeat('s', count($columns));
                $values = array_values($data);

                $sql = "INSERT INTO `responses` ($colList) VALUES ($placeholders)";
                $stmt = $conn->prepare($sql);
                if ($stmt) {
                    $params = array_merge([$types], $values);
                    $refs = [];
                    foreach ($params as $k => $v) $refs[$k] = &$params[$k];
                    call_user_func_array([$stmt, 'bind_param'], $refs);

                    if ($stmt->execute()) {
                        echo "<h3 style='color:lightgreen;'>✅ Form submitted successfully!</h3>";
                        echo "<p><a href='index.php'>Submit another response</a></p>";
                    } else {
                        echo "Execute failed: " . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    echo "Prepare failed: " . $conn->error;
                }
            }
        } else {
            echo "Error reading table: " . $conn->error;
        }
    } else {
        echo "No valid fields submitted.";
    }
    ?>
<?php endif; ?>
</div>
<script>
    // Floating bubbles
    for (let i = 0; i < 15; i++) {
        let bubble = document.createElement("div");
        let size = Math.random() * 60 + 20;
        bubble.classList.add("bubble");
        bubble.style.width = `${size}px`;
        bubble.style.height = `${size}px`;
        bubble.style.left = `${Math.random() * window.innerWidth}px`;
        bubble.style.animationDuration = `${Math.random() * 10 + 5}s`;
        document.body.appendChild(bubble);
    }
</script>
</body>
</html>
<?php $conn->close(); ?>
