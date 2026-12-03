
<!DOCTYPE html>
<html lang="en">

<head>

    <title>D-Nothi & E-GP User Account / ID Management System</title>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>
        body {
            background: #f1f5f9;
            font-family: Arial, sans-serif;
        }

        .main-container {
            max-width: 850px;
            margin: 70px auto;
        }

        .main-card {
            border: none;
            border-radius: 12px;
            overflow: hidden;
        }

        .header {
            background: #0d6efd;
            color: white;
            padding: 30px 15px;
            text-align: center;
        }

        .header h2 {
            font-weight: bold;
        }

        .card-body {
            padding: 35px;
        }

        .form-label {
            font-weight: 600;
        }

        .btn-online {
            min-width: 190px;
        }

        .application-link {
            display: block;
            padding: 15px;
            margin-bottom: 12px;
            text-decoration: none;
            background: #f1f5f9;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            color: #084298;
            font-weight: 600;
            transition: 0.2s;
        }

        .application-link:hover {
            background: #0d6efd;
            color: white;
        }

        .footer {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            color: #6c757d;
        }
    </style>

</head>

<body>

<div class="container main-container">

    <div class="card shadow main-card">

        <!-- HEADER -->
        <div class="header">

            <h2>D-Nothi & E-GP</h2>

            <h5>User Account / ID Management System</h5>

        </div>


        <div class="card-body">

            <!-- APPLICATION SELECTION -->
            <form id="applicationForm">

                <div class="mb-4">

                    <label class="form-label">
                        Select Application Type
                    </label>

                    <select class="form-select form-select-lg"
                            id="app_type"
                            required>

                        <option value="">-- Select Application --</option>

                        <option value="dnothi_user_id" selected>
                            For D-Nothi New User ID
                        </option>

                        <option value="dnothi_user_assign">
                            For D-Nothi Doptor Assign
                        </option>

                        <option value="egp_user_id">
                            For E-GP New User ID
                        </option>

                    </select>

                </div>


                <div class="d-flex justify-content-center gap-3 flex-wrap">

                    <button type="submit"
                            class="btn btn-primary btn-lg px-5">

                        Submit

                    </button>

                    <button type="button"
                            class="btn btn-success btn-lg btn-online"
                            data-bs-toggle="modal"
                            data-bs-target="#onlineModal">

                        Online Application

                    </button>

                </div>

            </form>

        </div>


        <!-- FOOTER -->
        <div class="footer">

            D-Nothi & E-GP User Account / ID Management System

        </div>

    </div>

</div>


<!-- =====================================
     ONLINE APPLICATION MODAL
===================================== -->

<div class="modal fade"
     id="onlineModal"
     tabindex="-1"
     aria-labelledby="onlineModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header bg-primary text-white">

                <h5 class="modal-title" id="onlineModalLabel">
                    Online Application
                </h5>

                <button type="button"
                        class="btn-close btn-close-white"
                        data-bs-dismiss="modal">
                </button>

            </div>


            <div class="modal-body">

                <p class="text-muted">
                    Select an application to continue:
                </p>

                <a href="d_nothi_user.php?app_type=dnothi_user_id"
                   class="application-link">

                    1. D-Nothi New User ID

                </a>

                <a href="d_nothi_assign.php?app_type=dnothi_user_assign"
                   class="application-link">

                    2. D-Nothi Doptor Assign

                </a>

                <a href="e_gp_user.php"
                   class="application-link">

                    3. E-GP New User ID

                </a>

            </div>


            <div class="modal-footer">

                <button type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                    Close

                </button>

            </div>

        </div>

    </div>

</div>


<!-- =====================================
     APPLICATION REDIRECT
===================================== -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.getElementById('applicationForm').addEventListener('submit', function(e) {

    e.preventDefault();

    const appType = document.getElementById('app_type').value;

    if (appType === '') {
        alert('Please select an application type.');
        return;
    }

    if (appType === 'dnothi_user_id') {

        window.location.href = 'd_nothi_user.php?app_type=dnothi_user_id';

    }

    else if (appType === 'dnothi_user_assign') {

        window.location.href = 'd_nothi_assign.php?app_type=dnothi_user_assign';

    }

    else if (appType === 'egp_user_id') {

        window.location.href = 'e_gp_user.php';

    }

});

</script>

</body>
</html>
