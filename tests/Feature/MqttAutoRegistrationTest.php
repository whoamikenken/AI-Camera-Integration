<?php

namespace Tests\Feature;

use App\Console\Commands\MqttListenCommand;
use App\Events\DeviceStatusUpdated;
use App\Jobs\ProcessTelemetryPacketJob;
use App\Models\Device;
use App\Services\ImageStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PhpMqtt\Client\MqttClient;
use Tests\TestCase;

class MqttAutoRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeHarness(): object
    {
        return new class extends MqttListenCommand
        {
            public function dispatchRawMessage(
                string $topic,
                string $rawMessage,
                MqttClient $mqtt,
                ImageStorageService $storageService
            ): void {
                $this->handleMessage($topic, $rawMessage, $mqtt, $storageService);
            }
        };
    }

    public function test_online_message_stages_inactive_device_until_admin_activates(): void
    {
        Event::fake([DeviceStatusUpdated::class]);
        Queue::fake();

        $deviceId = '1026230';
        Cache::forget("device_hb_throttle:{$deviceId}");
        Cache::forget("device_registered:{$deviceId}");

        $mockMqtt = $this->createMock(MqttClient::class);
        $mockMqtt->method('isConnected')->willReturn(true);
        // 1st VerifyPush sends PushAck x1 before dropping, then after activation Online sends Online-Ack x2 + 2nd VerifyPush sends PushAck x1 = 4 total
        $mockMqtt->expects($this->exactly(4))->method('publish');
        $mockStorage = $this->createMock(ImageStorageService::class);

        $harness = $this->makeHarness();

        // 1. Unknown camera initiates connection with Online packet -> staged as inactive (SEC-13)
        $onlinePayload = json_encode([
            'operator' => 'Online',
            'info' => [
                'facesluiceId' => $deviceId,
                'facesname' => 'Lobby X40Y Camera',
                'ip' => '192.168.10.55',
            ],
        ]);

        $harness->dispatchRawMessage('mqtt/face/basic', $onlinePayload, $mockMqtt, $mockStorage);

        $device = Device::where('device_id', $deviceId)->first();
        $this->assertNotNull($device);
        $this->assertFalse((bool) $device->is_active);
        $this->assertSame('Lobby X40Y Camera', $device->name);
        $this->assertSame('192.168.10.55', $device->ip_address);
        $this->assertSame("mqtt/face/{$deviceId}", $device->mqtt_topic);
        $this->assertNotNull($device->last_heartbeat_at);
        Event::assertNotDispatched(DeviceStatusUpdated::class);

        // 2. VerifyPush while inactive must be dropped
        $verifyPayloadDropped = json_encode([
            'operator' => 'VerifyPush',
            'info' => [
                'facesluiceId' => $deviceId,
                'RecordID' => 9001,
                'personId' => 42,
                'time' => now()->toDateTimeString(),
            ],
        ]);

        $harness->dispatchRawMessage("mqtt/face/{$deviceId}/Rec", $verifyPayloadDropped, $mockMqtt, $mockStorage);
        Queue::assertNotPushed(ProcessTelemetryPacketJob::class);

        // 3. Admin approves and activates the device, clearing registration cache
        $device->update(['is_active' => true]);
        Cache::forget("device_registered:{$deviceId}");

        $harness->dispatchRawMessage('mqtt/face/basic', $onlinePayload, $mockMqtt, $mockStorage);
        Event::assertDispatched(DeviceStatusUpdated::class);

        $verifyPayloadAccepted = json_encode([
            'operator' => 'VerifyPush',
            'info' => [
                'facesluiceId' => $deviceId,
                'RecordID' => 9002,
                'personId' => 42,
                'time' => now()->toDateTimeString(),
            ],
        ]);

        $harness->dispatchRawMessage("mqtt/face/{$deviceId}/Rec", $verifyPayloadAccepted, $mockMqtt, $mockStorage);
        Queue::assertPushed(ProcessTelemetryPacketJob::class);
    }

    public function test_heartbeat_message_stages_inactive_device_via_handle_message(): void
    {
        Event::fake([DeviceStatusUpdated::class]);

        $deviceId = '1026231';
        Cache::forget("device_hb_throttle:{$deviceId}");
        Cache::forget("device_registered:{$deviceId}");

        $mockMqtt = $this->createMock(MqttClient::class);
        $mockStorage = $this->createMock(ImageStorageService::class);

        $harness = $this->makeHarness();

        $hbPayload = json_encode([
            'operator' => 'HeartBeat',
            'info' => [
                'facesluiceId' => $deviceId,
                'time' => now()->toDateTimeString(),
            ],
        ]);

        $harness->dispatchRawMessage('mqtt/face/heartbeat', $hbPayload, $mockMqtt, $mockStorage);

        $device = Device::where('device_id', $deviceId)->first();
        $this->assertNotNull($device);
        $this->assertFalse((bool) $device->is_active);
        $this->assertSame("Camera {$deviceId}", $device->name);
        $this->assertSame("mqtt/face/{$deviceId}", $device->mqtt_topic);
        $this->assertNotNull($device->last_heartbeat_at);
        Event::assertNotDispatched(DeviceStatusUpdated::class);
    }

    public function test_online_without_ip_does_not_throw_and_manually_disabled_device_stays_inactive(): void
    {
        Event::fake([DeviceStatusUpdated::class]);

        $deviceId = '1026232';
        Cache::forget("device_hb_throttle:{$deviceId}");
        Cache::forget("device_registered:{$deviceId}");

        $disabled = Device::create([
            'device_id' => $deviceId,
            'name' => 'Disabled Cam',
            'ip_address' => '10.0.0.5',
            'is_active' => false,
        ]);

        $mockMqtt = $this->createMock(MqttClient::class);
        $mockStorage = $this->createMock(ImageStorageService::class);

        $harness = $this->makeHarness();

        $onlinePayload = json_encode([
            'operator' => 'Online',
            'info' => [
                'facesluiceId' => $deviceId,
            ],
        ]);

        $harness->dispatchRawMessage('mqtt/face/basic', $onlinePayload, $mockMqtt, $mockStorage);

        $this->assertFalse((bool) $disabled->fresh()->is_active);
        Event::assertNotDispatched(DeviceStatusUpdated::class);
    }
}
