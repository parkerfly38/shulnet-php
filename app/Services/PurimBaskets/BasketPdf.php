<?php

namespace App\Services\PurimBaskets;

use App\Models\BasketCampaign;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Illuminate\Support\Collection;

/**
 * Basket labels and cards on US Letter sheets. Text is drawn at exact places, not laid out from HTML, so that it lands on
 * the label stock, every sender fits (long lists carry on to another label or card), and Hebrew reads correctly.
 */
class BasketPdf
{
    /** Points; 72 to an inch. Labels match Avery 5163 (2 x 4 in, 10 a sheet). */
    private const LABELS = [
        'columns' => 2, 'rows' => 5, 'left' => 11.25, 'top' => 36, 'across' => 301.5, 'down' => 144,
        'width' => 288, 'height' => 144, 'padding' => 12, 'centered' => false, 'border' => false, 'sender_size' => 8,
    ];

    /** Four to a sheet, to cut apart or print on postcard stock (Avery 8387, 4.25 x 5.5 in). */
    private const CARDS = [
        'columns' => 2, 'rows' => 2, 'left' => 0, 'top' => 0, 'across' => 306, 'down' => 396,
        'width' => 306, 'height' => 396, 'padding' => 30, 'centered' => true, 'border' => true, 'sender_size' => 10,
    ];

    private const LINE_HEIGHT = 1.25;

    /** A space that lines don't break at, so a sender's name stays on one line where it fits. */
    private const HARD_SPACE = "\u{00A0}";

    /** The sheet being drawn, LABELS or CARDS. */
    private array $sheet;

    private Canvas $canvas;

    private FontMetrics $metrics;

    private string $regular;

    private string $bold;

    /** @param  Collection<int, array{name: string, address: list<string>, senders: list<string>}>  $recipients */
    public function labels(Collection $recipients): string
    {
        return $this->draw(self::LABELS, $recipients, fn (array $recipient) => [
            ...$this->lines($recipient['name'], 12, true, 2),
            ...collect($recipient['address'])->flatMap(fn (string $line) => $this->lines($line, 9, false, 2))->take(4),
        ]);
    }

    /** @param  Collection<int, array{name: string, address: list<string>, senders: list<string>}>  $recipients */
    public function cards(BasketCampaign $campaign, Collection $recipients): string
    {
        return $this->draw(self::CARDS, $recipients, fn (array $recipient) => [
            ...$this->lines($campaign->greeting ?: __('Happy Purim!'), 18, true),
            ['text' => '', 'size' => 10, 'bold' => false],
            ...$this->lines($recipient['name'], 13, true, 2),
            ['text' => '', 'size' => 10, 'bold' => false],
        ]);
    }

    /** @param  callable(array): list<array{text: string, size: float, bold: bool}>  $heading  the lines above the senders */
    private function draw(array $sheet, Collection $recipients, callable $heading): string
    {
        $this->start($sheet);

        $place = 0;
        foreach ($recipients as $recipient) {
            foreach ($this->pieces($recipient, $heading($recipient)) as $lines) {
                if ($place === $sheet['columns'] * $sheet['rows']) {
                    $this->canvas->new_page();
                    $place = 0;
                }
                $this->drawPiece($place++, $lines);
            }
        }

        return $this->canvas->output();
    }

    private function start(array $sheet): void
    {
        $this->sheet = $sheet;

        /** @var Dompdf $dompdf the app's PDF settings, on a sheet of our own */
        $dompdf = app('dompdf.wrapper')->getDomPDF();
        $options = clone $dompdf->getOptions();
        $options->setDefaultPaperSize('letter');
        $options->setDefaultPaperOrientation('portrait');
        // Only the letters used, or each file carries two whole fonts.
        $options->setIsFontSubsettingEnabled(true);

        $dompdf = new Dompdf($options);
        $this->canvas = $dompdf->getCanvas();
        $this->metrics = $dompdf->getFontMetrics();
        $this->regular = $this->metrics->getFont('DejaVu Sans');
        $this->bold = $this->metrics->getFont('DejaVu Sans', 'bold');
    }

    /**
     * One recipient's labels or cards, as lines of text: the senders that fit under the heading, then as many more pieces
     * as it takes to list the rest under the name alone.
     *
     * @return list<list<array{text: string, size: float, bold: bool}>>
     */
    private function pieces(array $recipient, array $heading): array
    {
        $sheet = $this->sheet;
        $size = $sheet['sender_size'];
        $names = array_map(fn (string $name) => preg_replace('/\s+/u', self::HARD_SPACE, trim($name)), $recipient['senders']);
        $senders = $this->lines(__('From: :senders', ['senders' => implode(self::HARD_SPACE.'• ', $names)]), $size, false);
        $fits = fn (array $above) => max(1, (int) floor(($sheet['height'] - 2 * $sheet['padding'] - self::height($above)) / ($size * self::LINE_HEIGHT)));

        $first = $fits($heading);
        if (count($senders) <= $first) {
            return [[...$heading, ...$senders]];
        }

        // The page count is a line of its own, so leave room for it on every piece.
        $continued = $this->lines($recipient['name'], 12, true, 1);
        $rest = array_chunk(array_slice($senders, $first - 1), max(1, $fits($continued) - 1));
        $pieces = [[...$heading, ...array_slice($senders, 0, $first - 1)], ...array_map(fn (array $lines) => [...$continued, ...$lines], $rest)];

        foreach ($pieces as $index => $lines) {
            $pieces[$index][] = [
                'text' => VisualText::line(__(':page of :pages', ['page' => $index + 1, 'pages' => count($pieces)])),
                'size' => $size,
                'bold' => true,
            ];
        }

        return $pieces;
    }

    /**
     * Text broken at spaces to fit the sheet's width, ready to draw.
     *
     * @return list<array{text: string, size: float, bold: bool}>
     */
    private function lines(string $text, float $size, bool $bold, ?int $most = null): array
    {
        $width = $this->sheet['width'] - 2 * $this->sheet['padding'];
        $measure = fn (string $part) => $this->metrics->getTextWidth($part, $bold ? $this->bold : $this->regular, $size);
        $space = $measure(' ');

        $lines = [];
        $line = '';
        $used = 0.0;
        foreach (preg_split('/[ \t\r\n]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            foreach ($measure($word) > $width ? $this->breakUp($word) : [$word] as $part) {
                $partWidth = $measure($part);
                if ($line !== '' && $used + $space + $partWidth > $width) {
                    $lines[] = $line;
                    $line = '';
                    $used = 0.0;
                }
                $used += ($line === '' ? 0 : $space) + $partWidth;
                $line .= ($line === '' ? '' : ' ').$part;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return array_map(
            fn (string $line) => ['text' => VisualText::line($line), 'size' => $size, 'bold' => $bold],
            array_slice($lines, 0, $most),
        );
    }

    /** @return list<string> a name or word too wide for a line, in pieces that fit */
    private function breakUp(string $word): array
    {
        return array_merge(...array_map(fn (string $part) => mb_str_split($part, 15), explode(self::HARD_SPACE, $word)));
    }

    private function drawPiece(int $place, array $lines): void
    {
        $sheet = $this->sheet;
        $left = $sheet['left'] + ($place % $sheet['columns']) * $sheet['across'];
        $top = $sheet['top'] + intdiv($place, $sheet['columns']) * $sheet['down'];

        if ($sheet['border']) {
            $this->canvas->rectangle($left, $top, $sheet['width'], $sheet['height'], [0.8, 0.8, 0.8], 0.5);
        }

        $y = $top + $sheet['padding'];
        foreach ($lines as $line) {
            $font = $line['bold'] ? $this->bold : $this->regular;
            $x = $left + ($sheet['centered']
                ? ($sheet['width'] - $this->metrics->getTextWidth($line['text'], $font, $line['size'])) / 2
                : $sheet['padding']);
            $this->canvas->text($x, $y, $line['text'], $font, $line['size']);
            $y += $line['size'] * self::LINE_HEIGHT;
        }
    }

    private static function height(array $lines): float
    {
        return array_sum(array_map(fn (array $line) => $line['size'] * self::LINE_HEIGHT, $lines));
    }
}
