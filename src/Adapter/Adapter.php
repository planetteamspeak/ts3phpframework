<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Adapter;

use PlanetTeamSpeak\TeamSpeak3Framework\Exception\AdapterException;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\Profiler;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\Profiler\Timer;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\SerializeHelper;
use PlanetTeamSpeak\TeamSpeak3Framework\Transport\TCP;
use PlanetTeamSpeak\TeamSpeak3Framework\Transport\Transport;

/**
 * @class PlanetTeamSpeak\TeamSpeak3Framework\Adapter\Adapter
 * @brief Provides low-level methods for concrete adapters to communicate with a TeamSpeak 3 Server.
 */
abstract class Adapter
{
    /**
     * Stores user-provided options.
     *
     * @var array|null
     */
    protected ?array $options = null;

    /**
     * Stores an PlanetTeamSpeak\TeamSpeak3Framework\Transport\Transport object.
     *
     * @var Transport|null
     */
    protected ?Transport $transport = null;

    /**
     * The PlanetTeamSpeak\TeamSpeak3Framework\Adapter\Adapter constructor.
     *
     * @param array $options
     * @throws AdapterException
     */
    public function __construct(array $options)
    {
        $this->options = $options;

        if ($this->transport === null) {
            $this->syn();
        }
    }

    /**
     * The PlanetTeamSpeak\TeamSpeak3Framework\Adapter\Adapter destructor.
     *
     * @return void
     */
    abstract public function __destruct();

    /**
     * Connects the PlanetTeamSpeak\TeamSpeak3Framework\Transport\Transport object and performs initial actions on the remote
     * server.
     *
     * @return void
     * @throws AdapterException
     */
    abstract protected function syn(): void;

    /**
     * Returns the data to serialize.
     *
     * @return array
     */
    public function __serialize(): array
    {
        return ["options" => $this->options];
    }

    /**
     * Restores the serialized data and reconnects to the remote server.
     *
     * @param array $data
     * @return void
     * @throws AdapterException
     */
    public function __unserialize(array $data): void
    {
        $data = SerializeHelper::normalize($data);

        $this->options = $data["options"] ?? null;

        $this->syn();
    }

    /**
     * Returns the profiler timer used for this connection adapter.
     *
     * @return Timer
     */
    public function getProfiler(): Timer
    {
        return Profiler::get(spl_object_hash($this));
    }

    /**
     * Returns the transport object used for this connection adapter.
     *
     * @return Transport|null
     */
    public function getTransport(): ?Transport
    {
        return $this->transport;
    }

    /**
     * Loads the transport object object used for the connection adapter and passes a given set
     * of options.
     *
     * @param array $options
     * @param string $transport
     * @return void
     */
    protected function initTransport(array $options, string $transport = TCP::class): void
    {
        $this->transport = new $transport($options);
    }

    /**
     * Returns the hostname or IPv4 address the underlying PlanetTeamSpeak\TeamSpeak3Framework\Transport\Transport object
     * is connected to.
     *
     * @return string
     */
    public function getTransportHost(): string
    {
        return $this->getTransport()->getConfig("host", "0.0.0.0");
    }

    /**
     * Returns the port number of the server the underlying PlanetTeamSpeak\TeamSpeak3Framework\Transport\Transport object
     * is connected to.
     *
     * @return string
     */
    public function getTransportPort(): string
    {
        return $this->getTransport()->getConfig("port", "0");
    }
}
