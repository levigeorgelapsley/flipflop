<?php
declare(strict_types=1);

// Module 0: secure login with role-based access (Program Specification item 1, Figure 52).

route('GET', '/', function () {
    $u = current_user();
    redirect($u ? home_path_for($u) : 'login');
});

route('GET', '/login', fn() => login_page());
route('POST', '/login', fn() => login_page());

function login_page(): string
{
    if ($u = current_user()) {
        redirect(home_path_for($u));
    }
    return with_form(
        function () {
            $email = (string) input('email');
            $password = (string) ($_POST['password'] ?? '');
            $errors = [];
            if ($email === '') {
                $errors['email'] = 'Enter your email address.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Enter an email address like name@example.com.';
            }
            if ($password === '') {
                $errors['password'] = 'Enter your password.';
            }
            if ($errors) {
                throw new UserError('Please fix the highlighted fields.', $errors);
            }
            $user = attempt_login($email, $password);
            $next = $_SESSION['after_login'] ?? null;
            login_session($user);
            // Only return to a page inside this app, never to another site.
            if (is_string($next) && str_starts_with($next, base_path() . '/') && !preg_match('#//|\\\\|[\r\n]#', $next)) {
                $inside = substr($next, strlen(base_path()));
                $owner = $user['role'] === ROLE_OWNER;
                if ($owner === str_starts_with($inside, '/portal')) {
                    redirect($inside);
                }
            }
            redirect(home_path_for($user));
        },
        function (array $errors, array $state) {
            unset($GLOBALS['__old']['password']);
            return render('auth/login', ['title' => 'Log in', 'errors' => $errors, 'state' => $state], 'layout_public');
        }
    );
}

route('POST', '/logout', function () {
    logout_session();
    flash('success', 'You have logged out.');
    redirect('login');
});
