<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\ApiLogger\Test\Unit\Model\Recording;

use Hryvinskyi\ActivityLog\Api\ActivityBuilderInterface;
use Hryvinskyi\ActivityLog\Api\ActivityRecorderInterface;
use Hryvinskyi\ActivityLog\Api\MillisecondClockInterface;
use Hryvinskyi\ApiLogger\Api\Data\LogEntryInterface;
use Hryvinskyi\ApiLogger\Api\LogEntryRepositoryInterface;
use Hryvinskyi\ApiLogger\Model\Recording\EndpointMasker;
use Hryvinskyi\ApiLogger\Model\Recording\EndpointPolicy;
use Hryvinskyi\ApiLogger\Model\Recording\ErrorMessage;
use Hryvinskyi\ApiLogger\Model\Recording\LogEntryAssembler;
use Hryvinskyi\ApiLogger\Model\Recording\RestCallRecorder;
use Hryvinskyi\ApiLogger\Model\Recording\RestOutcome;
use Hryvinskyi\ApiLogger\Model\Recording\RoutePath;
use Hryvinskyi\ClientAddress\Api\ClientAddressInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A call's entry keeps the visitor's address the store's client-address reader answers; a call whose address is not
 * known keeps none
 */
class RestCallRecorderTest extends TestCase
{
    /**
     * @var list<string|null> the address of every entry assembled
     */
    private array $assembledAddresses = [];

    /**
     * @param string $clientAddress
     * @param string|null $expected
     * @return void
     */
    #[DataProvider('addresses')]
    public function testTheEntryKeepsTheAddressTheClientAddressReaderAnswers(
        string $clientAddress,
        ?string $expected
    ): void {
        $this->recorder($clientAddress)->record(
            [
                'endpoint' => '/V1/products',
                'method' => 'GET',
                'pattern' => null,
                'headers' => [],
                'body' => null,
                'startedAtMs' => 1000,
            ],
            ['code' => 200, 'headers' => [], 'body' => null, 'exception' => false]
        );

        self::assertSame([$expected], $this->assembledAddresses);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public static function addresses(): array
    {
        return [
            'known' => ['203.0.113.77', '203.0.113.77'],
            'not known' => ['', null],
        ];
    }

    /**
     * A recorder that keeps every response, whose visitor's address is the one given
     *
     * @param string $clientAddress
     * @return RestCallRecorder
     */
    private function recorder(string $clientAddress): RestCallRecorder
    {
        $policy = $this->createStub(EndpointPolicy::class);
        $policy->method('keepsResponse')->willReturn(true);
        $masker = $this->createStub(EndpointMasker::class);
        $masker->method('mask')->willReturnArgument(0);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $journal = $this->createStub(ActivityRecorderInterface::class);
        $journal->method('record')->willReturn(7);
        $clock = $this->createStub(MillisecondClockInterface::class);
        $clock->method('nowMs')->willReturn(1250);
        $address = $this->createStub(ClientAddressInterface::class);
        $address->method('current')->willReturn($clientAddress);

        return new RestCallRecorder(
            $policy,
            $this->assembler(),
            new RestOutcome(),
            new RoutePath(),
            $this->createStub(ActivityBuilderInterface::class),
            $journal,
            $this->createStub(LogEntryRepositoryInterface::class),
            $stores,
            $address,
            $clock,
            new NullLogger(),
            $this->createStub(ErrorMessage::class),
            $masker
        );
    }

    /**
     * An assembler that notes the address of every entry it is asked for
     *
     * @return LogEntryAssembler
     */
    private function assembler(): LogEntryAssembler
    {
        $entry = $this->createStub(LogEntryInterface::class);
        $entry->method('setActivityId')->willReturnSelf();
        $entry->method('setCorrelationId')->willReturnSelf();
        $assembler = $this->createStub(LogEntryAssembler::class);
        $assembler->method('assemble')->willReturnCallback(
            function (
                array $call,
                array $response,
                float $durationMs,
                ?int $storeId,
                ?string $ipAddress
            ) use ($entry): LogEntryInterface {
                $this->assembledAddresses[] = $ipAddress;

                return $entry;
            }
        );

        return $assembler;
    }
}
