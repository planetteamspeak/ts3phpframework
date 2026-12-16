<?php

namespace PlanetTeamSpeak\TeamSpeak3Framework\Transport;

use PlanetTeamSpeak\TeamSpeak3Framework\Exception\ServerQueryException;
use PlanetTeamSpeak\TeamSpeak3Framework\Exception\TransportException;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\Signal;
use PlanetTeamSpeak\TeamSpeak3Framework\Helper\StringHelper;

/**
 * Class TCP
 * @package PlanetTeamSpeak\TeamSpeak3Framework\Transport
 * @class TCP
 * @brief Class for connecting to a remote server through TCP.
 */
class TCP extends Transport
{
    /**
     * Connects to a remote server.
     *
     * @return void
     * @throws TransportException
     * @throws ServerQueryException
     */
    public function connect(): void
    {
        if ($this->stream !== null) {
            return;
        }

        $host = strval($this->config["host"]);
        $port = strval($this->config["port"]);
        $timeout = intval($this->config["timeout"]);
        $blocking = intval($this->config["blocking"]);

        if (empty($this->config["ssh"])) {
            $address = "tcp://" . (str_contains($host, ":") ? "[" . $host . "]" : $host) . ":" . $port;
            $verify = !empty($this->config["tls_verify"]);
            $options = empty($this->config["tls"]) ? [] : ["ssl" => ["allow_self_signed" => !$verify, "verify_peer" => $verify, "verify_peer_name" => $verify]];
            $errno = 0;
            $errstr = '';

            $this->stream = $this->openSocket($address, $errno, $errstr, $this->config["timeout"], $options);

            if ($this->stream === false) {
                $message = $errstr ?: "failed to connect to server '$host:$port'";
                throw new TransportException(StringHelper::factory($message)->toUtf8()->toString(), $errno);
            }

            if (!empty($this->config["tls"])) {
                if (!$this->enableCrypto()) {
                    $this->disconnect();
                    throw new TransportException("failed to enable TLS for server '$host:$port'");
                }
            }
        } else {
            $this->session = @ssh2_connect($host, $port);

            if ($this->session === false) {
                throw new TransportException("failed to establish secure shell connection to server '" . $this->config["host"] . ":" . $this->config["port"] . "'");
            }

            if (!@ssh2_auth_password($this->session, $this->config["username"], $this->config["password"])) {
                throw new ServerQueryException("invalid loginname or password", 0x208);
            }

            $this->stream = @ssh2_shell($this->session, "raw");

            if ($this->stream === false) {
                throw new TransportException("failed to open a secure shell on server '" . $this->config["host"] . ":" . $this->config["port"] . "'");
            }
        }

        @stream_set_timeout($this->stream, $timeout);
        @stream_set_blocking($this->stream, $blocking ? 1 : 0);
    }

    /**
     * Opens the TCP socket.
     *
     * @return mixed
     */
    protected function openSocket(string $address, int &$errno, string &$errstr, int $timeout, array $options): mixed
    {
        return @stream_socket_client($address, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, stream_context_create($options));
    }

    /**
     * Enables TLS encryption on the connected stream.
     *
     * @return bool
     */
    protected function enableCrypto(): bool
    {
        return stream_socket_enable_crypto($this->stream, true, STREAM_CRYPTO_METHOD_SSLv23_CLIENT);
    }

    /**
     * Disconnects from a remote server.
     *
     * @return void
     */
    public function disconnect(): void
    {
        if ($this->stream === null) {
            return;
        }

        if (is_resource($this->stream)) {
            @fclose($this->stream);
        }

        $this->stream = null;

        if (is_resource($this->session)) {
            @ssh2_disconnect($this->session);
        }

        $this->session = null;

        Signal::getInstance()->emit(strtolower($this->getAdapterType()) . "Disconnected");
    }

    /**
     * Reads data from the stream.
     *
     * @param integer $length
     * @return StringHelper
     * @throws TransportException
     * @throws ServerQueryException
     */
    public function read(int $length = 4096): StringHelper
    {
        $this->connect();
        $this->waitForReadyRead();

        $data = @stream_get_contents($this->stream, $length);

        Signal::getInstance()->emit(strtolower($this->getAdapterType()) . "DataRead", $data);

        if ($data === false || ($data === "" && feof($this->stream))) {
            $this->disconnect();
            throw new TransportException("connection to server '" . $this->config["host"] . ":" . $this->config["port"] . "' lost");
        }

        return new StringHelper($data);
    }

    /**
     * Reads a single line of data from the stream.
     *
     * @param string $token
     * @return StringHelper
     * @throws TransportException
     * @throws ServerQueryException
     */
    public function readLine(string $token = "\n"): StringHelper
    {
        $this->connect();

        $line = StringHelper::factory("");

        while (!$line->endsWith($token)) {
            $this->waitForReadyRead();

            $data = $this->readLineChunk();

            Signal::getInstance()->emit(strtolower($this->getAdapterType()) . "DataRead", $data);

            if ($data === false || $data === '') {
                // A non-blocking socket can report EOF as an empty read or a
                // false read without making feof() true immediately. Treat
                // both forms as a closed raw TCP connection so readLine()
                // cannot spin forever. Non-blocking SSH streams are the one
                // supported exception: they can return false temporarily
                // after a partial line has been received.
                $temporary_non_blocking_ssh_read = !$this->config["blocking"] && !empty($this->config["ssh"]);

                if ($data === '' || feof($this->stream) || !$temporary_non_blocking_ssh_read) {
                    $this->disconnect();
                    throw new TransportException("connection to server '" . $this->config["host"] . ":" . $this->config["port"] . "' lost");
                }
            } else {
                $line->append($data);
            }
        }

        return $line->trim();
    }

    /**
     * Reads the next available part of a line from the stream.
     *
     * A non-blocking SSH stream can return false after returning a partial
     * line, even though the remainder of that line arrives shortly after.
     * Keeping this operation separate also allows transports to specialize
     * how chunks are retrieved.
     *
     * @return string|false
     */
    protected function readLineChunk(): string|false
    {
        return @fgets($this->stream, 4096);
    }

    /**
     * Writes data to the stream.
     *
     * @param string $data
     * @return void
     * @throws TransportException
     * @throws ServerQueryException
     */
    public function send(string $data): void
    {
        $this->connect();

        $length = strlen($data);
        $written = 0;

        while ($written < $length) {
            $result = $this->write(substr($data, $written));

            if ($result === false || $result === 0) {
                throw new TransportException("failed to write to server '" . $this->config["host"] . ":" . $this->config["port"] . "'");
            }

            $written += $result;
        }

        Signal::getInstance()->emit(strtolower($this->getAdapterType()) . "DataSend", $data);
    }

    /**
     * Writes a chunk to the underlying stream.
     *
     * @return int|false
     */
    protected function write(string $data): int|false
    {
        return @fwrite($this->stream, $data);
    }

    /**
     * Writes a line of data to the stream.
     *
     * @param string $data
     * @param string $separator
     * @return void
     * @throws TransportException
     * @throws ServerQueryException
     */
    public function sendLine(string $data, string $separator = "\n"): void
    {
        $size = strlen($data);
        $pack = 4096;

        if ($size === 0) {
            $this->send($separator);
            return;
        }

        for ($seek = 0; $seek < $size;) {
            $rest = $size - $seek;
            $pack = min($rest, $pack);
            $buff = substr($data, $seek, $pack);
            $seek = $seek + $pack;

            if ($seek >= $size) {
                $buff .= $separator;
            }

            $this->send($buff);
        }
    }
}
