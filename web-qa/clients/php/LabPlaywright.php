<?php

declare(strict_types=1);

/**
* Cliente mínimo do protocolo remoto do Playwright (run-server) em PHP:
* WebSocket + mensagens JSON. Só o necessário para abrir páginas, preencher,
* clicar e capturar telas no navegador do serviço web-qa do Lab.
*/
final class LabPlaywright {
    private $sock;
    private int $id = 0;
    /** @var array<string, array{type: string, initializer: array}> */
    private array $objects = array();

    public function __construct( string $host = 'web-qa', int $port = 3000, string $version = '1.65.1' ) {
        if (!preg_match('/^[a-zA-Z0-9.-]+$/D', $host) || $port < 1 || $port > 65535
            || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $version)) {
            throw new InvalidArgumentException('Host, porta ou versão inválidos');
        }
        $this->sock = @stream_socket_client( "tcp://$host:$port", $errno, $errstr, 10 );
        if ( ! $this->sock ) {
            throw new RuntimeException( "conexão: $errstr" );
        }
        stream_set_timeout($this->sock, 70);
        $key = base64_encode( random_bytes( 16 ) );
        $this->write( "GET / HTTP/1.1\r\nHost: $host:$port\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\nUser-Agent: Playwright/$version (x64; debian 12) node/22.0\r\nx-playwright-browser: chromium\r\nx-playwright-launch-options: {\"headless\":true}\r\n\r\n" );
        $head = '';
        while ( ! str_contains( $head, "\r\n\r\n" ) ) {
            $c = fread( $this->sock, 1 );
            if ( '' === $c || false === $c ) {
                throw new RuntimeException( 'handshake: ' . $head );
            }
            $head .= $c;
            if (strlen($head) > 16384) {
                throw new RuntimeException('Resposta de handshake longa demais');
            }
        }
        $accept = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        if (!str_starts_with($head, 'HTTP/1.1 101 ')
            || !preg_match('/^Sec-WebSocket-Accept: *' . preg_quote($accept, '/') . '\r?$/mi', $head)) {
            throw new RuntimeException('Handshake recusado: ' . strtok($head, "\r\n"));
        }
    }

    private function write(string $data): void {
        for ($offset = 0, $length = strlen($data); $offset < $length; $offset += $written) {
            $written = fwrite($this->sock, substr($data, $offset));
            if (!$written) {
                throw new RuntimeException('Falha ao escrever no WebSocket');
            }
        }
    }

    private function read_exact( int $n ): string {
        $buf = '';
        while ( strlen( $buf ) < $n ) {
            $chunk = fread( $this->sock, $n - strlen( $buf ) );
            if ( '' === $chunk || false === $chunk ) {
                $meta = stream_get_meta_data( $this->sock );
                throw new RuntimeException( $meta['timed_out'] ? 'tempo esgotado' : 'conexão fechada' );
            }
            $buf .= $chunk;
        }
        return $buf;
    }

    private function send_frame( string $payload, int $opcode = 1 ): void {
        $len  = strlen( $payload );
        $head = chr( 0x80 | $opcode );
        if ( $len < 126 ) {
            $head .= chr( 0x80 | $len );
        } elseif ( $len < 65536 ) {
            $head .= chr( 0x80 | 126 ) . pack( 'n', $len );
        } else {
            $head .= chr( 0x80 | 127 ) . pack( 'J', $len );
        }
        $mask = random_bytes( 4 );
        $out  = '';
        for ( $i = 0; $i < $len; $i++ ) {
            $out .= $payload[ $i ] ^ $mask[ $i % 4 ];
        }
        $this->write( $head . $mask . $out );
    }

    private function read_message(): string {
        $message = '';
        while ( true ) {
            $h      = $this->read_exact( 2 );
            $fin    = ord( $h[0] ) & 0x80;
            $opcode = ord( $h[0] ) & 0x0f;
            $len    = ord( $h[1] ) & 0x7f;
            if ( 126 === $len ) {
                $len = unpack( 'n', $this->read_exact( 2 ) )[1];
            } elseif ( 127 === $len ) {
                $len = unpack( 'J', $this->read_exact( 8 ) )[1];
            }
            if ($len < 0 || $len > 64 * 1024 * 1024 - strlen($message)) {
                throw new RuntimeException('Mensagem WebSocket excede 64 MiB');
            }
            $data = $len ? $this->read_exact( $len ) : '';
            if ( 9 === $opcode ) {
                $this->send_frame( $data, 10 );
                continue;
            }
            if ( 8 === $opcode ) {
                throw new RuntimeException( 'servidor fechou: ' . substr( $data, 2 ) );
            }
            if ( 10 === $opcode ) {
                continue;
            }
            $message .= $data;
            if ( $fin ) {
                return $message;
            }
        }
    }

    /** Chama um método de um objeto remoto e devolve o resultado. */
    private function call( string $guid, string $method, array $params = array() ): array {
        $id = ++$this->id;
        $this->send_frame(
            json_encode(
                array(
                    'id'       => $id,
                    'guid'     => $guid,
                    'method'   => $method,
                    'params'   => (object) $params,
                    'metadata' => array(
                        'wallTime' => (int) ( microtime( true ) * 1000 ),
                        'apiName'  => '',
                        'internal' => false,
                    ),
                ),
                JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )
        );
        while ( true ) {
            $msg = json_decode( $this->read_message(), true, 512, JSON_THROW_ON_ERROR );
            if ( isset( $msg['id'] ) ) {
                if ( $msg['id'] !== $id ) {
                    continue;
                }
                if ( isset( $msg['error'] ) ) {
                    throw new RuntimeException( "$method: " . ( $msg['error']['error']['message'] ?? json_encode( $msg['error'] ) ) );
                }
                return $msg['result'] ?? array();
            }
            if ( '__create__' === ( $msg['method'] ?? '' ) ) {
                $this->objects[ $msg['params']['guid'] ] = array(
                    'type'        => $msg['params']['type'],
                    'initializer' => $msg['params']['initializer'],
                );
            }
        }
    }

    /* ---------------- atalhos ---------------- */

    public function browser(): string {
        $this->call( '', 'initialize', array( 'sdkLanguage' => 'javascript' ) );
        foreach ( $this->objects as $guid => $o ) {
            if ( 'Playwright' === $o['type'] && ! empty( $o['initializer']['preLaunchedBrowser']['guid'] ) ) {
                return $o['initializer']['preLaunchedBrowser']['guid'];
            }
        }
        throw new RuntimeException( 'sem navegador pré-aberto' );
    }

    /** @return array{context: string, page: string, frame: string} */
    public function page( string $browser, array $context = array() ): array {
        $ctx  = $this->call( $browser, 'newContext', $context + array( 'viewport' => array( 'width' => 1366, 'height' => 900 ), 'locale' => 'pt-BR', 'timezoneId' => 'America/Sao_Paulo' ) )['context']['guid'];
        $page = $this->call( $ctx, 'newPage' )['page']['guid'];
        return array(
            'context' => $ctx,
            'page'    => $page,
            'frame'   => $this->objects[ $page ]['initializer']['mainFrame']['guid'],
        );
    }

    public function goto( array $p, string $url ): ?int {
        $r = $this->call( $p['frame'], 'goto', array( 'url' => $url, 'timeout' => 60000, 'waitUntil' => 'load' ) );
        $resp = $r['response']['guid'] ?? null;
        return $resp ? (int) ( $this->objects[ $resp ]['initializer']['status'] ?? 0 ) : null;
    }

    public function screenshot( array $p, string $file, bool $full = true ): void {
        $r = $this->call( $p['page'], 'screenshot', array( 'timeout' => 60000, 'type' => 'png', 'fullPage' => $full, 'caret' => 'hide', 'animations' => 'disabled' ) );
        $png = base64_decode($r['binary'], true);
        if ($png === false || file_put_contents($file, $png) !== strlen($png)) {
            throw new RuntimeException("Falha ao gravar captura em $file");
        }
    }

    public function click(array $page, string $selector): void {
        $this->call($page['frame'], 'click', ['selector' => $selector, 'strict' => true, 'timeout' => 15000]);
    }

    public function fill(array $page, string $selector, string $value): void {
        $this->call($page['frame'], 'fill', ['selector' => $selector, 'value' => $value, 'strict' => true, 'timeout' => 15000]);
    }

    public function close(): void {
        fclose( $this->sock );
    }
}

