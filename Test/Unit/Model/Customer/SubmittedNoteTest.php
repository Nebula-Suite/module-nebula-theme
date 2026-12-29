<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Model\Customer;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Nebula\Theme\Api\V1\CustomerNoteManagerInterface;
use Nebula\Theme\Model\Customer\NoteText;
use Nebula\Theme\Model\Customer\SubmittedNote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SubmittedNoteTest extends TestCase
{
    public function testAnEditedNoteIsReturnedNormalized(): void
    {
        self::assertSame("Prefers pickup\nCall first", $this->read($this->post(" Prefers pickup\r\nCall first \n", '')));
    }

    public function testAClearedNoteIsAnEdit(): void
    {
        self::assertSame('', $this->read($this->post('', 'Old note')));
    }

    public function testAnUntouchedNoteIsLeftAlone(): void
    {
        self::assertNull($this->read($this->post("Line one\r\nLine two", "Line one\nLine two")));
    }

    public function testARoleWithoutThePermissionChangesNothing(): void
    {
        self::assertNull($this->read($this->post('New', 'Old'), false));
    }

    #[DataProvider('malformedProvider')]
    public function testAFormWithoutAUsableNoteChangesNothing(mixed $submitted): void
    {
        self::assertNull($this->read($submitted));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function malformedProvider(): array
    {
        return [
            'absent' => [null],
            'a string' => ['note'],
            'no text' => [['original' => 'x']],
            'text is an array' => [['text' => ['x']]],
        ];
    }

    public function testLengthIsCountedInCharacters(): void
    {
        $longest = str_repeat('é', CustomerNoteManagerInterface::MAX_LENGTH);
        self::assertSame($longest, $this->read($this->post($longest, '')));

        $this->expectException(LocalizedException::class);
        $this->read($this->post($longest . 'é', ''));
    }

    /**
     * @return array{text: string, original: string}
     */
    private function post(string $text, string $original): array
    {
        return ['text' => $text, 'original' => (new NoteText())->fingerprint($original)];
    }

    private function read(mixed $submitted, bool $allowed = true): ?string
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->with('nebula_customer_note')->willReturn($submitted);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with('Nebula_Theme::customer_note')->willReturn($allowed);

        return (new SubmittedNote($authorization, new NoteText()))->read($request);
    }
}
