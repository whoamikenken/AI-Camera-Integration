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

    public function test_online_message_auto_registers_active_device_and_allows_subsequent_telemetry(): void
    {
        Event::fake([DeviceStatusUpdated::class]);
        Queue::fake();

        $deviceId = '1026230';
        Cache::forget("device_hb_throttle:{$deviceId}");
        Cache::forget("device_registered:{$deviceId}");

        $mockMqtt = $this->createMock(MqttClient::class);
        $mockMqtt->method('isConnected')->willReturn(true);
        $mockMqtt->expects($this->exactly(3))->method('publish'); // Online-Ack x2 + PushAck x1
        $mockStorage = $this->createMock(ImageStorageService::class);

        $harness = $this->makeHarness();

        // 1. Camera initiates connection with Online packet on mqtt/face/basic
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
        $this->assertTrue((bool) $device->is_active);
        $this->assertSame('Lobby X40Y Camera', $device->name);
        $this->assertSame('192.168.10.55', $device->ip_address);
        $this->assertSame("mqtt/face/{$deviceId}", $device->mqtt_topic);
        $this->assertNotNull($device->last_heartbeat_at);
        Event::assertDispatched(DeviceStatusUpdated::class);

        // 2. Immediately following VerifyPush must be accepted (not dropped by negative cache)
        $verifyPayload = json_encode([
            'operator' => 'VerifyPush',
            'info' => [
                'facesluiceId' => $deviceId,
                'RecordID' => 9001,
                'personId' => 42,
                'time' => now()->toDateTimeString(),
            ],
        ]);

        $harness->dispatchRawMessage("mqtt/face/{$deviceId}/Rec", $verifyPayload, $mockMqtt, $mockStorage);

        Queue::assertPushed(ProcessTelemetryPacketJob::class);
    }

    public function test_heartbeat_message_auto_registers_active_device_via_handle_message(): void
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
        $this->assertTrue((bool) $device->is_active);
        $this->assertSame("Camera {$deviceId}", $device->name);
        $this->assertSame("mqtt/face/{$deviceId}", $device->mqtt_topic);
        $this->assertNotNull($device->last_heartbeat_at);
        Event::assertDispatched(DeviceStatusUpdated::class);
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
