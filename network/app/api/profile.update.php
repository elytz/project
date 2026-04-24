<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/tag_matcher.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$user = Auth::requireUser(true);
$in = Http::input();

$name        = Http::sanitize($in['name']          ?? '', 80);
$country     = Http::sanitize($in['country']       ?? '', 60);
$city        = Http::sanitize($in['city']          ?? '', 60);
$role        = Http::sanitize($in['role']          ?? '', 40);
$whatYouDo   = Http::sanitize($in['what_you_do']   ?? '', 120);
$whatISolve  = Http::sanitize($in['what_i_solve']  ?? '', 240);
$whatIExpect = Http::sanitize($in['what_i_expect'] ?? '', 240);
$bio         = Http::sanitize($in['bio']           ?? '', 280);
$interests   = Http::sanitize($in['interests']     ?? '', 400);
$linkedin    = Http::sanitize($in['linkedin']      ?? '', 300);

$errors = [];
if ($name === '')                                         $errors[] = 'Name is required';
if ($country === '')                                      $errors[] = 'Country is required';
if ($city === '')                                         $errors[] = 'City is required';
$allowedRoles = ['Founder', 'Service Provider', 'Investor', 'Job Seeker', 'Other'];
if (!in_array($role, $allowedRoles, true))                $errors[] = 'Valid role is required';
if ($whatYouDo === '')                                    $errors[] = 'Tell us what you do';
if ($linkedin !== '' && !Http::validUrl($linkedin))       $errors[] = 'LinkedIn must be a valid URL';
if ($errors) Http::jsonError(400, implode('. ', $errors));

$interestsList      = array_values(array_filter(array_map('trim', explode(',', $interests)), fn($s) => $s !== ''));
$interestsCanonical = TagMatcher::canonicalizeInterestsFast($interests);

Db::collection('users')->updateOne(
    ['_id' => $user['_id']],
    ['$set' => [
        'name'                => $name,
        'location'            => ['country' => $country, 'city' => $city],
        'role'                => $role,
        'what_you_do'         => $whatYouDo,
        'what_i_solve'        => $whatISolve,
        'what_i_expect'       => $whatIExpect,
        'bio'                 => $bio !== '' ? $bio : null,
        'interests'           => $interestsList,
        'interests_canonical' => $interestsCanonical,
        'linkedin'            => $linkedin !== '' ? $linkedin : null,
        'updated_at'          => new UTCDateTime(),
    ]]
);

Http::jsonSuccess();
