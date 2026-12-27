<?php

namespace Negahi\CardToCard;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * What connects one phone to this site, once, in the next ten minutes. Whoever
 * has it can confirm payments, so show it only to the shop's manager.
 *
 * @implements Arrayable<string, mixed>
 */
final class PairingLink implements Arrayable, JsonSerializable
{
    /**
     * @param  int  $phone  the phone's id, for CardToCard::connected()
     * @param  int  $expiresAt  in Unix seconds
     */
    public function __construct(
        public readonly int $phone,
        public readonly string $address,
        public readonly string $code,
        public readonly int $expiresAt,
    ) {}

    /** Opens the app on a phone that has it, and connects it after a question. */
    public function url(): string
    {
        return 'card-to-card://pair?'.http_build_query(['site' => $this->address, 'code' => $this->code], '', '&', PHP_QUERY_RFC3986);
    }

    /** The link as a QR code, in SVG. Its colours are fixed, because cameras need a light background. */
    public function qr(): string
    {
        $matrix = Encoder::encode($this->url(), ErrorCorrectionLevel::M())->getMatrix();
        $size = $matrix->getWidth();
        $path = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $path .= $matrix->get($x, $y) === 1 ? "M$x {$y}h1v1h-1z" : '';
            }
        }
        $box = $size + 8; // four empty squares on each side

        return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"-4 -4 $box $box\" shape-rendering=\"crispEdges\" role=\"img\" aria-label=\"QR\">"
            ."<path fill=\"#fff\" d=\"M-4-4h{$box}v{$box}h-{$box}z\"/><path fill=\"#0a0b0d\" d=\"$path\"/></svg>";
    }

    /** @return array{phone: int, address: string, code: string, url: string, qr: string, expires_at: int} */
    public function toArray(): array
    {
        return [
            'phone' => $this->phone,
            'address' => $this->address,
            'code' => $this->code,
            'url' => $this->url(),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr()),
            'expires_at' => $this->expiresAt,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
