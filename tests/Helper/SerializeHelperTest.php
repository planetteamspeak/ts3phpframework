<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Tests\Helper;

use PHPUnit\Framework\TestCase;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\SerializeHelper;

class SerializeHelperTest extends TestCase
{
    public function testNormalizeKeepsPlainKeys()
    {
        $data = ["config" => ["host" => "127.0.0.1"], "nodeId" => 1, 0 => "numeric"];

        $this->assertSame($data, SerializeHelper::normalize($data));
    }

    public function testNormalizeStripsProtectedPrefix()
    {
        $data = ["\0*\0config" => ["host" => "127.0.0.1"]];

        $this->assertSame(["config" => ["host" => "127.0.0.1"]], SerializeHelper::normalize($data));
    }

    public function testNormalizeStripsPrivatePrefix()
    {
        $data = ["\0Some\\Class\\Name\0storage" => ["a" => "b"]];

        $this->assertSame(["storage" => ["a" => "b"]], SerializeHelper::normalize($data));
    }
}
