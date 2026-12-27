<?php
declare(strict_types=1);

/*
 * This endpoint is a protocol hook, not a complete device enrollment system.
 * It intentionally refuses requests until a device key is provisioned.
 */
function api_encrypted_request(array $in): never {
    api_reply([
        'ok'=>false,
        'error'=>'device_enrollment_required',
        'message'=>'Per-device key provisioning and Android Keystore pairing must be completed before encrypted API calls.'
    ],403);
}