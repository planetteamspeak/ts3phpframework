<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Tests\Transport;

use PHPUnit\Framework\TestCase;
use PlanetTeamSpeak\TeamSpeak3Framework\Adapter\MockServerQuery;
use PlanetTeamSpeak\TeamSpeak3Framework\Transport\MockTCP;

class TransportSerializeTest extends TestCase
{
    private array $config = ["host" => "0.0.0.0", "port" => 10011, "timeout" => 10, "blocking" => 1];

    public function testSerializeContainsOnlyConfig()
    {
        $transport = new MockTCP($this->config);

        $this->assertSame(["config" => $transport->getConfig()], $transport->__serialize());
    }

    public function testRoundTripRestoresConfigAndReconnects()
    {
        $transport = new MockTCP($this->config);

        $restored = unserialize(serialize($transport));

        $this->assertInstanceOf(MockTCP::class, $restored);
        $this->assertSame($transport->getConfig(), $restored->getConfig());
        $this->assertTrue($restored->isConnected());
    }

    public function testLegacySleepPayloadCanBeRestored()
    {
        // Payload format written by older versions that used __sleep() (protected property name is mangled).
        $config = serialize(["host" => "legacy.example", "port" => 10011, "timeout" => 10, "blocking" => 1]);
        $class = MockTCP::class;
        $payload = 'O:' . strlen($class) . ':"' . $class . '":1:{s:9:"' . "\0*\0" . 'config";' . $config . '}';

        $restored = unserialize($payload);

        $this->assertInstanceOf(MockTCP::class, $restored);
        $this->assertSame("legacy.example", $restored->getConfig("host"));
        $this->assertTrue($restored->isConnected());
    }

    public function testAdapterRoundTripReinitializesTransport()
    {
        $adapter = new MockServerQuery(["host" => "0.0.0.0", "port" => 10011]);

        $this->assertSame(["options"], array_keys($adapter->__serialize()));

        $restored = unserialize(serialize($adapter));

        $this->assertInstanceOf(MockServerQuery::class, $restored);
        $this->assertInstanceOf(MockTCP::class, $restored->getTransport());
        $this->assertSame("0.0.0.0", $restored->getTransport()->getConfig("host"));
    }
}
