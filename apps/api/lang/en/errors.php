<?php

declare(strict_types=1);

// API error messages (App\Shared\Http\ApiErrors). Keys are the error codes.
return [
    'bad_request' => 'The request could not be understood.',
    'unauthenticated' => 'Please sign in to continue.',
    'forbidden' => 'You do not have permission to do this.',
    'not_found' => 'We could not find what you were looking for.',
    'method_not_allowed' => 'This action is not supported here.',
    'conflict' => 'This conflicts with a change made elsewhere. Please refresh and try again.',
    'session_expired' => 'Your session has expired. Please refresh the page.',
    'validation_failed' => 'Some details need attention.',
    'too_many_requests' => 'Too many attempts. Please wait a moment and try again.',
    'server_error' => 'Something went wrong on our side. Please try again.',
    'service_unavailable' => 'Marketeka is down for maintenance. Please try again soon.',
    'feature_off' => 'This part of Marketeka is switched off for now. Please try again later.',
    'generic' => 'The request failed.',
];
