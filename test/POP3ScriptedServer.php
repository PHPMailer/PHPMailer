<?php

/**
 * PHPMailer - Scripted POP3 server for tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2020 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test;

use PHPMailer\PHPMailer\POP3;

/**
 * A POP3 client connected to one end of a socket pair, with the server's replies already waiting for it.
 *
 * Works like SMTPScriptedServer. Socket pairs are not available on Windows,
 * so tests using this class should be skipped there.
 */
class POP3ScriptedServer extends POP3
{
    /**
     * @var string Everything the server says after its greeting, in order.
     */
    public $replies = '';

    /**
     * @var string Everything the client has sent.
     */
    public $received = '';

    /**
     * @var resource The server's end of the socket pair.
     */
    private $server;

    public function connect($host, $port = false, $tval = 30)
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if (false === $pair) {
            return false;
        }
        $this->pop_conn = $pair[0];
        $this->server = $pair[1];
        stream_set_timeout($this->pop_conn, $tval);
        fwrite($this->server, $this->replies);
        $this->connected = true;

        return true;
    }

    public function disconnect()
    {
        parent::disconnect();
        $this->received = (string) stream_get_contents($this->server);
        fclose($this->server);
    }
}
