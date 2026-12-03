
<?php

$employee_id = '';

if (isset($_POST['submit'])) {

    // Get five digits
    $first_digit  = $_POST['first_digit'] ?? '';
    $second_digit = $_POST['second_digit'] ?? '';
    $third_digit  = $_POST['third_digit'] ?? '';
    $fourth_digit = $_POST['fourth_digit'] ?? '';
    $fifth_digit  = $_POST['fifth_digit'] ?? '';

    // Validate five digits
    $digits = [
        $first_digit,
        $second_digit,
        $third_digit,
        $fourth_digit,
        $fifth_digit
    ];

    $valid = true;

    foreach ($digits as $digit) {
        if (!preg_match('/^[0-9]$/', $digit)) {
            $valid = false;
            break;
        }
    }

    if ($valid) {

        // Step 1: Multiplication logic

        // First digit × 2
        $first_digit_2nd_step = (int)$first_digit * 2;

        // Second digit × 1
        $second_digit_2nd_step = (int)$second_digit;

        // Third digit × 2
        $third_digit_2nd_step = (int)$third_digit * 2;

        // Fourth digit × 1
        $fourth_digit_2nd_step = (int)$fourth_digit;

        // Fifth digit × 2
        $fifth_digit_2nd_step = (int)$fifth_digit * 2;


        // Step 2: Sum individual digits
        function sumDigits($num) {

            $num = (string)$num;
            $total = 0;

            for ($i = 0; $i < strlen($num); $i++) {
                $total += (int)$num[$i];
            }

            return $total;
        }


        // Step 3: Calculate digit sums
        $sum_1st_digit = sumDigits($first_digit_2nd_step);

        $sum_3rd_digit = sumDigits($third_digit_2nd_step);

        $sum_5th_digit = sumDigits($fifth_digit_2nd_step);


        // Step 4: Calculate total
        $result =
            $sum_1st_digit +
            $second_digit_2nd_step +
            $sum_3rd_digit +
            $fourth_digit_2nd_step +
            $sum_5th_digit;


        // Step 5: Calculate last digit
        if ($result < 10) {

            $last_digit = $result;

        } else {

            $last_digit = (10 - ($result % 10)) % 10;

        }


        // Step 6: Generate Employee ID
        $employee_id =
            $first_digit .
            $second_digit .
            $third_digit .
            $fourth_digit .
            $fifth_digit .
            '-' .
            $last_digit;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <title>Employee ID Generator V2</title>

    <meta charset="utf-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        .digit-input {
            width: 60px;
            height: 55px;
            text-align: center;
            font-size: 24px;
            font-weight: bold;
            margin: 3px;
        }
    </style>

</head>

<body>

<div class="container mt-5">

    <h2 class="text-uppercase text-center text-muted">
        Employee ID Generator V2
    </h2>

    <p class="text-uppercase text-center text-muted">
        BCIC Officers/Staff Employee ID Generator
    </p>

    <h1 class="text-center text-uppercase text-success">
        Employee ID is:

        <b class="text-danger">
            <?php echo htmlspecialchars($employee_id); ?>
        </b>
    </h1>

    <form action="index.php" method="POST">

        <div class="row">

            <div class="col-sm-4"></div>

            <div class="col-sm-4 text-center">

                <?php
                $input_names = [
                    'first_digit',
                    'second_digit',
                    'third_digit',
                    'fourth_digit',
                    'fifth_digit'
                ];

                foreach ($input_names as $index => $name) {
                ?>

                    <input
                        class="digit-input"
                        type="text"
                        maxlength="1"
                        name="<?php echo $name; ?>"
                        required
                        inputmode="numeric"
                        pattern="[0-9]"
                        <?php echo $index === 0 ? 'autofocus' : ''; ?>
                        oninput="moveNext(this)"
                    >

                <?php } ?>

            </div>

            <div class="col-sm-4"></div>

        </div>

        <br>

        <div class="row">

            <div class="col-sm-4"></div>

            <div class="col-sm-4">

                <div class="d-grid gap-2">

                    <button
                        type="submit"
                        name="submit"
                        class="btn btn-primary text-uppercase"
                    >
                        Create EMP ID
                    </button>

                </div>

            </div>

            <div class="col-sm-4"></div>

        </div>

    </form>

</div>

<script>

// Automatically move to next input
function moveNext(input) {

    input.value = input.value.replace(/[^0-9]/g, '').slice(0, 1);

    if (input.value.length === 1) {

        let inputs = document.querySelectorAll('.digit-input');

        let index = Array.from(inputs).indexOf(input);

        if (index < inputs.length - 1) {
            inputs[index + 1].focus();
        }
    }
}

// Backspace moves to previous input
document.querySelectorAll('.digit-input').forEach(function(input, index) {

    input.addEventListener('keydown', function(e) {

        if (e.key === 'Backspace' && this.value === '' && index > 0) {

            document.querySelectorAll('.digit-input')[index - 1].focus();

        }

    });

});

</script>

</body>
</html>
