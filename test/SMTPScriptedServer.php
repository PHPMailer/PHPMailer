<?php

/**
 * PHPMailer - Scripted SMTP server for tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2020 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test;

use PHPMailer\PHPMailer\SMTP;

/**
 * An SMTP client connected to one end of a socket pair, with the server's replies already waiting for it.
 *
 * This lets a test see how PHPMailer handles a particular conversation with a server
 * without needing a real SMTP server such as BadSMTP.
 * Give it to PHPMailer with `setSMTPInstance()`, then check what the client sent with `received()`.
 * Socket pairs are not available on Windows, so tests using this class should be skipped there.
 */
class SMTPScriptedServer extends SMTP
{
    /**
     * @var string Everything the server says after its greeting, in order.
     */
    public $replies = '';

    /**
     * @var bool Whether the server stops sending once it has given its replies.
     */
    public $closeAfterReplies = false;

    /**
     * @var string|null The server's greeting, which SMTP::connect() then reads and checks,
     *                  or null to start straight after the greeting.
     */
    public $greeting = null;

    /**
     * @var resource The server's end of the socket pair.
     */
    private $server;

    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        if (null !== $this->greeting) {
            return parent::connect($host, $port, $timeout, $options);
        }
        $this->smtp_conn = $this->getSMTPConnection($host, $port, $timeout, $options);

        return false !== $this->smtp_conn;
    }

    protected function getSMTPConnection($host, $port = null, $timeout = 30, $options = [])
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if (false === $pair) {
            return false;
        }
        $this->server = $pair[1];
        fwrite($this->server, $this->greeting . $this->replies);
        if ($this->closeAfterReplies) {
            stream_socket_shutdown($this->server, STREAM_SHUT_WR);
        }

        return $pair[0];
    }

    /**
     * Get everything the client has sent so far.
     *
     * @return string
     */
    public function received()
    {
        stream_set_blocking($this->server, false);

        return (string) stream_get_contents($this->server);
    }
}
