<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

/** Devices are shop settings: owners only (§4). */
class DevicePolicy
{
    public function update(User $user, Device $device): bool
    {
        return $device->shop && $user->isOwnerOf($device->shop);
    }

    public function delete(User $user, Device $device): bool
    {
        return $this->update($user, $device);
    }
}
