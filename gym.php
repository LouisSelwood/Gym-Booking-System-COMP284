<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Gym Class Booker</title>
</head>
<body>
<h1>Gym Session Booking</h1>

<?php
//reports any errors to the page
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

//sets up connection to the database
$db_hostname = "";
$db_database = "";
$db_username = "";
$db_password = "";
$db_charset  = "utf8mb4";

$dsn = "mysql:host=$db_hostname;dbname=$db_database;charset=$db_charset";
$opt = array(
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false
);

//escapes output to prevent XSS
function e($value){
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

//validates user inputs via regex
function isName($name){
    $nameRegex = "/^[a-z'](?!.*[-']{2})[a-z'\s-]*[^-]$/i";
    return (preg_match($nameRegex, $name));
}
function isPhoneNumber($phoneNumber){
    $numberRegex = "/^0(\d\s?){8,9}$/";
    return (preg_match($numberRegex, $phoneNumber));
}

//stores user input values
$sessionClass = isset($_POST['sessionClass']) ? trim($_POST['sessionClass']) : '';
$sessionTime  = isset($_POST['sessionTime'])  ? trim($_POST['sessionTime'])  : '';
$name         = isset($_POST['name'])         ? trim($_POST['name'])         : '';
$phoneNumber  = isset($_POST['phoneNumber'])  ? trim($_POST['phoneNumber'])  : '';
$dataSubmit   = isset($_POST['dataSubmit']);

//exits the application incase of error (instead of crashing)
try{
    //opens the current version of the database
    $pdo = new PDO($dsn,$db_username,$db_password,$opt);

    //checks whether any sessions have capacity
    $stmt = $pdo->prepare("select 1 from Sessions where capacity > 0 limit 1");
    $stmt->execute();
    $validSessions = $stmt->fetchColumn();

    if(empty($validSessions)){
        //if no sessions have capacity, displays apology to user
        echo "<h2>I'm sorry all sessions for next week are currently booked</h2>";
    }
    else{
        //selects all classes which still have capacity
        $stmt = $pdo->prepare("select distinct class from Sessions where capacity > 0 order by class");
        $stmt->execute();
        $classes = $stmt->fetchAll();

        //checks whether the class has already been picked
        if(empty($sessionClass)){
            $defaultOption = 'Select a class';
        }else{
            $defaultOption = '---> ' . $sessionClass;
        }

        //displays the class dropdown menu
        echo '<form action="gym.php" method="post">';
        echo '<label>Class:</label>
              <select name="sessionClass" onchange="this.form.submit()">
              <option value="">' . e($defaultOption) . '</option>';

        //displays all available classes
        foreach($classes as $row){
            echo '<option value="' . e($row['class']) . '">' . e($row['class']) . '</option>';
        }

        echo '</select></form>';

        //TIME SELECTION (displayed once the class has been selected)
        if(!empty($sessionClass)){
            //selects all sessions with capacity greater than 0 and orders them by day and time
            $stmt = $pdo->prepare(
                "select ID, dayOfWeek, timeInDay
                 from Sessions
                 where capacity > 0 and class = ?
                 order by case
                    when dayOfWeek = 'Monday' then 1
                    when dayOfWeek = 'Tuesday' then 2
                    when dayOfWeek = 'Wednesday' then 3
                    when dayOfWeek = 'Thursday' then 4
                    when dayOfWeek = 'Friday' then 5
                    else 6
                 end asc, timeInDay"
            );
            $stmt->execute([$sessionClass]);
            $sessions = $stmt->fetchAll();

            if(empty($sessionTime)){
                $defaultOption = 'Select a time';
            }else{
                foreach($sessions as $row){
                    if($row['ID'] == $sessionTime){
                        $defaultOption = '---> ' . $row['dayOfWeek'] . ', ' . $row['timeInDay'];
                    }
                }
            }

            //displays the time selection drop down menu
            echo '<form action="gym.php" method="post">';
            echo '<input type="hidden" name="sessionClass" value="' . e($sessionClass) . '">';
            echo '<label>Time:</label>
                  <select name="sessionTime" onchange="this.form.submit()">
                  <option value="">' . e($defaultOption) . '</option>';

            //displays all available times
            foreach($sessions as $row){
                echo '<option value="' . e($row['ID']) . '">' .
                     e($row['dayOfWeek'] . ', ' . $row['timeInDay']) .
                     '</option>';
            }

            echo '</select></form>';
        }

        //NAME AND PHONE NUMBER INFORMATION INPUT
        if(!empty($sessionClass) && !empty($sessionTime)){
            echo '<form action="gym.php" method="post">';
            echo '<input type="hidden" name="sessionClass" value="' . e($sessionClass) . '">';
            echo '<input type="hidden" name="sessionTime" value="' . e($sessionTime) . '">';
            echo '<label>Name: <input type="text" name="name" value="' . e($name) . '"></label><br>';
            echo '<label>Phone: <input type="text" name="phoneNumber" value="' . e($phoneNumber) . '"></label><br>';
            echo '<input type="submit" name="dataSubmit" value="submit">';
            echo '</form>';
        }

        //checks whether the submit button has been pressed
        if($dataSubmit){
            //checks whether all inputs have been filled
            if(empty($sessionClass) || empty($sessionTime) || empty($name) || empty($phoneNumber)){
                echo 'Please enter all text fields';
                exit;
            }

            //validates user inputs
            if(!isName($name)){
                echo "Error: " . e($name) . " is not a valid name<br>\n";
            }
            if(!isPhoneNumber($phoneNumber)){
                echo "Error: " . e($phoneNumber) . " is not a valid phone number<br>\n";
            }
            if(!isName($name) || !isPhoneNumber($phoneNumber)){
                exit;
            }

            //retrieves the information about the session selected
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "select ID, class, dayOfWeek, timeInDay, capacity
                 from Sessions
                 where ID = ? and class = ?
                 for update"
            );
            $stmt->execute([$sessionTime, $sessionClass]);
            $session = $stmt->fetch();

            if(!$session){
                $pdo->rollBack();
                echo 'Session Unsuccessfully Booked: Selected session not found';
                exit;
            }

            //subtracts one from the selected sessions capacity
            $stmt = $pdo->prepare(
                "update Sessions
                 set capacity = capacity - 1
                 where ID = ? and capacity > 0"
            );
            $stmt->execute([$session['ID']]);

            if($stmt->rowCount() !== 1){
                $pdo->rollBack();
                echo 'Session Unsuccessfully Booked: Selected session is full';
                exit;
            }

            //inserts the booking into the Bookings table
            $stmt = $pdo->prepare(
                "insert into Bookings (name, phoneNumber, class, dayOfWeek, timeInDay)
                 values (?,?,?,?,?)"
            );
            $stmt->execute([
                $name,
                $phoneNumber,
                $session['class'],
                $session['dayOfWeek'],
                $session['timeInDay']
            ]);

            $pdo->commit();

            echo "Session Successfully Booked<br>\n";
            echo e($session['class']) . ' - ' .
                 e($session['dayOfWeek']) . ', ' .
                 e($session['timeInDay']);
        }
    }
}
catch(PDOException $e){
    exit("PDO Error: " . e($e->getMessage()) . "<br>");
}
?>

</body>
</html>
