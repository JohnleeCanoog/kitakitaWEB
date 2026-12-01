<?php
/**
 * Reports from students / employers about a job or a person.
 * (Admins review them in handlers/admin.php.)
 */

const REPORT_REASONS = [
    'Unsafe or hazardous work',
    'Asked for payment or fees upfront',
    'Pay or terms were changed',
    'Scam or fake employer',
    'Did not show up',
    'Rude, unsafe or inappropriate behaviour',
    'Fake identity or documents',
    'Other',
];

/**
 * POST /reports   { reason, details?, job_id?  |  reported_user_id? }
 * About a job: send job_id (the reported user is that job's employer).
 * About a person: send reported_user_id.
 */
