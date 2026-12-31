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
     * @var string[] Further replies, one entry for each MAIL command, that are only given once it is received.
     *               A server that has something to say before that has ended the session.
     */
    public $messageReplies = [];

    /**
     * @var string A reply that is given while the client is still sending its message data.
     */
    public $dataReply = '';

    /**
     * @var resource The server's end of the socket pair.
     */
    private $server;

    /**
     * @var string What the server read when it started reading again after the client could not send any more.
     */
    private $read = '';

    public function connect($host, $port = null, $timeout = 30, $options = [])
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if (false === $pair) {
            return false;
        }
        $this->smtp_conn = $pair[0];
        $this->server = $pair[1];
        fwrite($this->server, $this->replies);
        if ($this->closeAfterReplies) {
            stream_socket_shutdown($this->server, STREAM_SHUT_WR);
        }

        return true;
    }

    public function client_send($data, $command = '')
    {
        if ('MAIL FROM' === $command && [] !== $this->messageReplies) {
            fwrite($this->server, array_shift($this->messageReplies));
        }

        if ('DATA' === $command && "DATA\r\n" !== $data && '' !== $this->dataReply) {
            fwrite($this->server, $this->dataReply);
            $this->dataReply = '';
        }

        $sent = parent::client_send($data, $command);
        if (strlen($data) !== $sent) {
            //The client gave up waiting for the server, which now carries on reading
            $this->read = $this->received();
        }

        return $sent;
    }

    /**
     * End the session, as a server does when the connection has been idle for too long.
     *
     * @param string $reply What the server says before it closes the connection, if anything.
     */
    public function endSession($reply = '')
    {
        fwrite($this->server, $reply);
        stream_socket_shutdown($this->server, STREAM_SHUT_WR);
    }

    /**
     * Get everything the client has sent so far.
     *
     * @return string
     */
    public function received()
    {
        stream_set_blocking($this->server, false);

        return $this->read . stream_get_contents($this->server);
    }
}
