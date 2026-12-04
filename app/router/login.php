<?php

$router->map('GET', '/login', 'App\controller\login\Login@show', 'login');
$router->map('POST', '/login', 'App\controller\login\Login@login', 'Customer Login');

// 1-Click Ephemeral Magic Auth Route for Dormant Re-Engagement
$router->map('GET', '/auth/magic', 'App\controller\login\MagicAuthController@consume', 'magicAuth');

// OAuth Routes
$router->map('GET', '/auth/google', 'App\controller\login\OAuthController@googleRedirect', 'googleAuth');
$router->map('GET', '/auth/google/callback', 'App\controller\login\OAuthController@googleCallback', 'googleCallback');
$router->map('GET', '/auth/callback/google', 'App\controller\login\OAuthController@googleCallback', 'googleCallbackCanonical');
$router->map('GET', '/auth/facebook', 'App\controller\login\OAuthController@facebookRedirect', 'facebookAuth');
$router->map('GET', '/auth/facebook/callback', 'App\controller\login\OAuthController@facebookCallback', 'facebookCallback');
$router->map('GET', '/auth/callback/facebook', 'App\controller\login\OAuthController@facebookCallback', 'facebookCallbackCanonical');
$router->map('GET', '/auth/apple', 'App\controller\login\OAuthController@appleRedirect', 'appleAuth');
$router->map('POST', '/auth/apple/callback', 'App\controller\login\OAuthController@appleCallback', 'appleCallbackPost');
$router->map('GET', '/auth/apple/callback', 'App\controller\login\OAuthController@appleCallback', 'appleCallbackGet');
$router->map('GET', '/auth/microsoft', 'App\controller\login\OAuthController@microsoftRedirect', 'microsoftAuth');
$router->map('GET', '/auth/microsoft/callback', 'App\controller\login\OAuthController@microsoftCallback', 'microsoftCallback');
$router->map('GET', '/auth/callback/microsoft', 'App\controller\login\OAuthController@microsoftCallback', 'microsoftCallbackCanonical');

// WebAuthn Routes
$router->map('GET|POST', '/webauthn/status', 'Src\functionality\WebAuthnFunctionality@getPasskeyStatus', 'WebAuthn Status');
$router->map('GET|POST', '/webauthn/register/options', 'Src\functionality\WebAuthnFunctionality@getRegistrationOptions', 'WebAuthn Register Options');
$router->map('POST', '/webauthn/register', 'Src\functionality\WebAuthnFunctionality@registerDevice', 'WebAuthn Register');
$router->map('GET|POST', '/webauthn/login/options', 'Src\functionality\WebAuthnFunctionality@getLoginOptions', 'WebAuthn Login Options');
$router->map('POST', '/webauthn/login', 'Src\functionality\WebAuthnFunctionality@login', 'WebAuthn Login');
$router->map('POST', '/webauthn/revoke', 'Src\functionality\WebAuthnFunctionality@revokeDevice', 'WebAuthn Revoke');

$adminPath = (string) ($_ENV['ADMIN_SECRET_PATH'] ?? getenv('ADMIN_SECRET_PATH') ?: '/lasu');
// Admin auth routes are registered in admin.php (showLogin + login + 2fa + setup + forgot + reset + logout)
// Keep only the /lasu disguise fallback here so legacy probes still get a 404
if ($adminPath !== '/lasu') {
    $router->map('GET', '/lasu', 'App\controller\login\Login@showAdminDisguised', 'Disguised Admin Probe');
}



// Forgot
$router->map('GET', '/login/forgot', 'App\controller\login\Forgot@show', 'Forgot');

// FORGOT_POST
$router->map('POST', '/login/forgot', 'App\controller\login\Forgot@verify', 'ForgotPost');


//admin SIGN OUT 
$router->map('GET', '/admin/signout', 'App\controller\login\Login@adminSignOut', 'ADMIN SIGN OUT');

// $router->map('GET', '/signout', 'App\controller\login\Login@adminSignOut', 'signout');

// LOG OUT PAGE
$router->map('GET', '/signout/[a:redirect]?', 'App\controller\LogoutController@signout', 'signout');

// CODE 


$router->map('GET', '/login/code', 'App\controller\login\Code@show', 'code');

$router->map('POST', '/login/code', 'App\controller\login\Code@verify', 'verify cost');

// Alias: partyplatform-style Security Verification URL. Same 2FA-code flow as /login/code.
$router->map('GET', '/verify-email', 'App\controller\login\Code@show', 'verify_email');

$router->map('POST', '/verify-email', 'App\controller\login\Code@verify', 'verify_email_post');

// Resend the emailed 2FA verification code
$router->map('POST', '/login/code/resend', 'App\controller\login\Code@resendCode', 'resend_code');

$router->map('POST', '/resendCode', 'App\controller\login\Code@resendCode', 'resend_code_alias');
// // forgot
// $router->map('GET', '/login/forgot', 'App\controller\login\Forgot@show', 'forgot_PASSWORD');

// $router->map('POST', '/login/forgot', 'App\controller\login\Forgot@verify', 'forgot_VERIFY');

// change password
$router->map('GET', '/login/changePW', 'App\controller\login\PassChange@show', 'ChangePW_PASSWORD');
$router->map('POST', '/login/changePW', 'App\controller\login\PassChange@verify', 'ChangePW_VERIFY');
$router->map('GET', '/changePW', 'App\controller\login\PassChange@show', 'ChangePW_PASSWORD_ALIAS');
$router->map('POST', '/changePW', 'App\controller\login\PassChange@verify', 'ChangePW_VERIFY_ALIAS');

// 401 fallback routes for shared-lib AuthGateMiddleware / PasswordRecoveryService
$router->map('GET|HEAD', '/error401', function () {
    http_response_code(401);
    view('errors.401');
}, 'auth_error_401');
$router->map('GET|HEAD', '/401', function () {
    http_response_code(401);
    view('errors.401');
}, 'auth_error_401_short');


