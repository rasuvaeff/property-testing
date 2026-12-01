<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Tests\Internal;

use Psr\EventDispatcher\EventDispatcherInterface;
use Rasuvaeff\PropertyTesting\Event\PropertyEvent;
use Rasuvaeff\PropertyTesting\Event\PropertyStarted;
use Rasuvaeff\PropertyTesting\Event\RunDiscarded;
use Rasuvaeff\PropertyTesting\Event\RunFailed;
use Rasuvaeff\PropertyTesting\Event\RunPassed;
use Rasuvaeff\PropertyTesting\Event\RunStarted;
use Rasuvaeff\PropertyTesting\Event\ShrinkAccepted;
use Rasuvaeff\PropertyTesting\Internal\VerboseListener;
use Testo\Application\Internal\MessengerHub;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Common\Messenger;
use Testo\Core\Log\Level;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(VerboseListener::class)]
final class VerboseListenerTest
{
    #[DataProvider('traceProvider')]
    public function rendersTheExactTrace(PropertyEvent $event, ?string $expected): void
    {
        $messenger = $this->messenger();
        $listener = new VerboseListener(messenger: $messenger);

        $listener->onEvent(event: $event);

        $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDOUT);
        Assert::same(count($messages), expected: $expected === null ? 0 : 1);

        if ($expected !== null) {
            Assert::same($messages[0]->content, expected: $expected);
            Assert::same($messages[0]->level, expected: Level::Info);
        }

        Assert::same($messenger->getMessages()->channel(Messenger::CHANNEL_STDERR), expected: []);
    }

    public static function traceProvider(): iterable
    {
        yield 'named arguments and final method separator' => [
            new RunStarted(propertyId: 'Suite::Case::check', attempt: 7, arguments: ['x' => 3, 'label' => 'ok']),
            'Property "check" attempt 7: x=3, label="ok"',
        ];
        yield 'standalone property name and no arguments' => [
            new RunStarted(propertyId: 'check', attempt: 2, arguments: []),
            'Property "check" attempt 2: ',
        ];
        yield 'passed attempt with in-body draws' => [
            new RunPassed(propertyId: 'Case::check', attempt: 4, arguments: [], draws: ['draw#0' => 9, 'draw#1' => false], labels: [], elapsedNs: 1),
            'Property "check" attempt 4 draws: draw#0=9, draw#1=false',
        ];
        yield 'failed attempt with in-body draws' => [
            new RunFailed(propertyId: 'Case::check', attempt: 5, arguments: [], draws: ['draw#0' => 8], failure: null, elapsedNs: 1),
            'Property "check" attempt 5 draws: draw#0=8',
        ];
        yield 'discarded attempt with in-body draws' => [
            new RunDiscarded(propertyId: 'Case::check', attempt: 6, arguments: [], draws: ['draw#0' => 7]),
            'Property "check" attempt 6 draws: draw#0=7',
        ];
        yield 'completed attempt without draws stays silent' => [
            new RunPassed(propertyId: 'Case::check', attempt: 4, arguments: ['x' => 1], draws: [], labels: [], elapsedNs: 1),
            null,
        ];
        yield 'accepted shrink renders both values' => [
            new ShrinkAccepted(propertyId: 'Case::check', step: 3, parameter: 'x', before: 12, after: 6),
            'Property "check" shrink step 3: x=12 -> 6',
        ];
        yield 'unrelated event stays silent' => [
            new PropertyStarted(propertyId: 'Case::check', seed: 1, runs: 2),
            null,
        ];
    }

    public function loggingFailureDoesNotAbortTheProperty(): void
    {
        $messenger = $this->messenger(fail: true);
        $listener = new VerboseListener(messenger: $messenger);

        $listener->onEvent(event: new RunStarted(propertyId: 'Case::check', attempt: 1, arguments: []));

        $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDOUT);
        Assert::same(count($messages), expected: 1);
        Assert::same($messages[0]->content, expected: 'Property "check" attempt 1: ');
    }

    private function messenger(bool $fail = false): MessengerHub
    {
        return new MessengerHub(new readonly class ($fail) implements EventDispatcherInterface {
            public function __construct(private bool $fail) {}

            #[\Override]
            public function dispatch(object $event): object
            {
                if ($this->fail) {
                    throw new \RuntimeException('Cannot dispatch a trace message');
                }

                return $event;
            }
        });
    }
}
