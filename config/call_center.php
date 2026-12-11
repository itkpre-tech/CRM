<?php
return [
    'first_days'=>env('CALL_CENTER_FIRST_REVIEW_DAYS',2),
    'second_days'=>env('CALL_CENTER_SECOND_REVIEW_DAYS',15),
    // Legacy-style HTTPS gateway, with explicit success acknowledgement. Disabled unless configured.
    'sms_url'=>env('CALL_CENTER_SMS_URL'),
    'sms_success'=>env('CALL_CENTER_SMS_SUCCESS'),
];
