<?php
declare(strict_types=1);

function api_log(?int $uid, string $event, string $detail=''): void {
    log_event($uid,$event,$detail);
}