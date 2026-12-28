<?php
return [
    'auto_assign_new_tenants' => env('BILLING_AUTO_ASSIGN_NEW_TENANTS', false),
    'metering_enabled' => env('BILLING_METERING_ENABLED', false),
    'enforcement_enabled' => env('BILLING_ENFORCEMENT_ENABLED', false),
    'usage_limits_enabled' => env('BILLING_USAGE_LIMITS_ENABLED', false),
    'invoicing_enabled' => env('BILLING_INVOICING_ENABLED', false),
];
