<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Adapter\ServerQuery;

use ArrayAccess;
use PlanetTeamSpeak\TeamSpeak3Framework\Exception\AdapterException;
use PlanetTeamSpeak\TeamSpeak3Framework\Exception\NodeException;
use PlanetTeamSpeak\TeamSpeak3Framework\Exception\ServerQueryException;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\Signal;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\StringHelper;
use PlanetTeamSpeak\TeamSpeak3Framework\Node\Host;
use PlanetTeamSpeak\TeamSpeak3Framework\TeamSpeak3;

/**
 * Class Event
 * @package PlanetTeamSpeak\TeamSpeak3Framework\Adapter\ServerQuery
 * @class Event
 * @brief Provides methods to analyze and format a ServerQuery event.
 */
class Event implements ArrayAccess
{
    /**
     * Stores the event type.
     *
     * @var StringHelper
     */
    protected StringHelper $type;

    /**
     * Stores the event data.
     *
     * @var array
     */
    protected array $data;

    /**
     * Stores the event data as an unparsed string.
     *
     * @var StringHelper
     */
    protected StringHelper $mesg;

    /**
     * Creates a new PlanetTeamSpeak\TeamSpeak3Framework\Adapter\ServerQuery\Event object.
     *
     * @param StringHelper $evt
     * @param Host|null $con
     * @throws AdapterException
     * @throws ServerQueryException
     */
    public function __construct(StringHelper $evt, ?Host $con = null)
    {
        if (!$evt->startsWith(TeamSpeak3::EVENT)) {
            throw new AdapterException("invalid notification event format");
        }

        $parts = $evt->split(TeamSpeak3::SEPARATOR_CELL, 2);
        $type = $parts[0];
        $data = $parts[1] ?? null;

        if (empty($data)) {
            throw new AdapterException("invalid notification event data");
        }

        $fake = new StringHelper(TeamSpeak3::ERROR . TeamSpeak3::SEPARATOR_CELL . "id" . TeamSpeak3::SEPARATOR_PAIR . 0 . TeamSpeak3::SEPARATOR_CELL . "msg" . TeamSpeak3::SEPARATOR_PAIR . "ok");
        $repl = new Reply([$data, $fake], $type);

        $this->type = $type->substr(strlen(TeamSpeak3::EVENT));
        $this->data = $repl->toList();
        $this->mesg = $data;

        Signal::getInstance()->emit("notifyEvent", $this, $con);
        Signal::getInstance()->emit("notify" . ucfirst($this->type), $this, $con);
    }

    /**
     * Returns the event type string.
     *
     * @return StringHelper
     */
    public function getType(): StringHelper
    {
        return $this->type;
    }

    /**
     * Returns the event data array.
     *
     * @return array
     */
    public function getData(): array
    {
        return $this->data;
    }

    /**
     * Returns the event data as an unparsed string.
     *
     * @return StringHelper
     */
    public function getMessage(): StringHelper
    {
        return $this->mesg;
    }

    /**
     * @ignore
     */
    public function offsetExists($offset): bool
    {
        return array_key_exists($offset, $this->data);
    }

    /**
     * @throws ServerQueryException
     * @ignore
     */
    public function offsetGet($offset): mixed
    {
        if (!$this->offsetExists($offset)) {
            throw new ServerQueryException("invalid parameter", 0x602);
        }

        return $this->data[$offset];
    }

    /**
     * @throws NodeException
     * @ignore
     */
    public function offsetSet($offset, $value): void
    {
        throw new NodeException("event '" . $this->getType() . "' is read only");
    }

    /**
     * @ignore
     */
    public function offsetUnset($offset): void
    {
        unset($this->data[$offset]);
    }

    /**
     * @throws ServerQueryException
     * @ignore
     */
    public function __get($offset)
    {
        return $this->offsetGet($offset);
    }

    /**
     * @throws NodeException
     * @ignore
     */
    public function __set($offset, $value)
    {
        $this->offsetSet($offset, $value);
    }
}
