<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/mail.php';
require_once __DIR__ . '/../../lib/turnstile.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/disposable_email.php';
require_once __DIR__ . '/../../lib/tag_matcher.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$in = Http::input();

$name        = Http::sanitize($in['name']          ?? '', 80);
$email       = strtolower(Http::sanitize($in['email'] ?? '', 200));
$password    = (string)($in['password'] ?? '');
$country     = Http::sanitize($in['country']       ?? '', 60);
$city        = Http::sanitize($in['city']          ?? '', 60);
$role        = Http::sanitize($in['role']          ?? '', 40);
$whatYouDo   = Http::sanitize($in['what_you_do']   ?? '', 120);
$whatISolve  = Http::sanitize($in['what_i_solve']  ?? '', 240);
$whatIExpect = Http::sanitize($in['what_i_expect'] ?? '', 240);
$interestsIn = Http::sanitize($in['interests']     ?? '', 400);
$linkedin    = Http::sanitize($in['linkedin']      ?? '', 300);
$captchaTok  = (string)($in['turnstile_token']     ?? '');

$errors = [];
if ($name === '')                                         $errors[] = 'Name is required';
if ($email === '' || !Http::validEmail($email))           $errors[] = 'Valid email is required';
if (strlen($password) < 8)                                $errors[] = 'Password must be at least 8 characters';
if ($country === '')                                      $errors[] = 'Country is required';
if ($city === '')                                         $errors[] = 'City is required';
$allowedRoles = ['Founder', 'Service Provider', 'Investor', 'Job Seeker', 'Other'];
if (!in_array($role, $allowedRoles, true))                $errors[] = 'Valid role is required';
if ($whatYouDo === '')                                    $errors[] = 'Tell us what you do';
if ($linkedin !== '' && !Http::validUrl($linkedin))       $errors[] = 'LinkedIn must be a valid URL';
if ($errors) Http::jsonError(400, implode('. ', $errors));

if (DisposableEmail::isBanned($email)) {
    Http::jsonError(400, 'Please use a real email address — disposable providers aren\'t allowed.');
}

// Captcha (skip only in dev)
if (!Turnstile::verify($captchaTok, Http::clientIp())) {
    Http::jsonError(400, 'Captcha verification failed. Please refresh and try again.');
}

// Rate-limit signup ATTEMPTS (not just successful ones) per IP per hour.
// Counting attempts before the email-existence check closes an enumeration
// side-channel where attackers learn which emails are registered by probing
// `409 already exists` vs `429 limited`.
$ip = Http::clientIp();
if ($ip !== '') {
    $since = new UTCDateTime((time() - 3600) * 1000);
    $attempts = Db::collection('signup_attempts');
    $count = $attempts->countDocuments(['ip' => $ip, 'created_at' => ['$gte' => $since]]);
    if ($count >= 5) Http::jsonError(429, 'Too many signup attempts from this address. Try again later.');
    $attempts->insertOne([
        'ip'         => $ip,
        'email'      => $email,
        'created_at' => new UTCDateTime(),
    ]);
}

$users = Db::collection('users');
if ($users->findOne(['email' => $email])) {
    Http::jsonError(409, 'An account with this email already exists.');
}

$interests = array_values(array_filter(array_map('trim', explode(',', $interestsIn)), fn($s) => $s !== ''));
// Canonical (vocab-mapped) tags drive the lead matcher. Fast literal pass —
// captures most cases; the worker can later upgrade this with the LLM
// canonicalizer if a user's interests don't map to anything literal.
$interestsCanonical = TagMatcher::canonicalizeInterestsFast($interestsIn);

$now = new UTCDateTime();
$insert = $users->insertOne([
    'email'                => $email,
    'password_hash'        => Auth::hashPassword($password),
    'name'                 => $name,
    'role'                 => $role,
    'location'             => ['country' => $country, 'city' => $city],
    'what_you_do'          => $whatYouDo,
    'what_i_solve'         => $whatISolve,
    'what_i_expect'        => $whatIExpect,
    'bio'                  => null,
    'avatar_url'           => null,
    'linkedin'             => $linkedin !== '' ? $linkedin : null,
    'interests'            => $interests,
    'interests_canonical'  => $interestsCanonical,
    'is_verified'          => false,
    'is_admin'             => false,
    'is_banned'            => false,
    'token_version'        => 1,
    'signup_ip'            => $ip,
    'created_at'           => $now,
    'last_active_at'       => $now,
]);

$userId = $insert->getInsertedId();

// Issue email verification token
$token = bin2hex(random_bytes(32));
Db::collection('email_tokens')->insertOne([
    'user_id'    => $userId,
    'token'      => $token,
    'purpose'    => 'verify',
    'created_at' => $now,
    'expires_at' => new UTCDateTime((time() + 86400) * 1000), // 24h
]);

$verifyUrl = rtrim(Config::require('APP_URL'), '/') . '/app/verify.php?token=' . $token;
Mailer::sendVerifyEmail($email, $name, $verifyUrl);

Http::jsonSuccess(['message' => 'Account created. Check your email to verify.']);
