<?php

/*
 * This file is part of EC-CUBE
 *
 * Copyright(c) EC-CUBE CO.,LTD. All Rights Reserved.
 *
 * https://www.ec-cube.co.jp/
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Plugin\SalesReport44\Tests\Web;

use Eccube\Entity\Master\OrderStatus;
use Eccube\Entity\Order;
use Eccube\Entity\Shipping;
use Plugin\SalesReport44\Service\SalesReportService;

final class ShippingDateTest extends SaleReportCommon
{
    private function addShipping(Order $Order, ?string $date): void
    {
        $Shipping = new Shipping();
        $Shipping->copyProperties($Order->getCustomer());
        $Shipping->setOrder($Order);
        $Shipping->setShippingDate($date ? new \DateTime($date) : null);
        $Order->addShipping($Shipping);
        $this->entityManager->persist($Shipping);
    }

    public function testCountEachOrderOnceOnItsLastShippingDate(): void
    {
        [$Split, $Partial, $Cancelled, $Later, $Unshipped] = $this->createOrderByCustomer(5);
        foreach ([$Split, $Partial, $Cancelled, $Later, $Unshipped] as $Order) {
            $Order->setOrderDate(new \DateTime('2024-03-28'));
            $Order->setPaymentTotal('1200');
            if ($Order !== $Unshipped) {
                $Order->getShippings()->first()->setShippingDate(new \DateTime('2024-04-01'));
            }
        }
        $this->addShipping($Split, '2024-03-31 23:59:59');
        $this->addShipping($Split, '2024-04-01');
        $this->addShipping($Partial, null);
        $this->addShipping($Later, '2024-05-01');
        $Cancelled->setOrderStatus($this->orderStatusRepository->find(OrderStatus::CANCEL));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $service = static::getContainer()->get(SalesReportService::class);
        $april = ['monthly_year' => 2024, 'monthly_month' => 4, 'date_basis' => 'shipping'];
        $data = $service->setReportType('term')->setTerm('monthly', $april)->getData();
        $this->assertSame(1, $data['raw']['2024-04-01']['time']);
        $this->assertSame(1200, (int) $data['raw']['total']['price']);
        $this->assertSame(1200, (int) $data['graph']['datasets']['data'][0]);

        foreach (['age', 'product'] as $type) {
            $result = $service->setReportType($type)->setTerm('monthly', $april)->getData();
            $this->assertSame(1, array_sum(array_column($result['raw'], 'time')));
        }

        // 旧形式の検索条件に戻したとき、出荷日の指定を引き継がない。
        unset($april['date_basis']);
        $this->assertNull($service->setReportType('term')->setTerm('monthly', $april)->getData()['raw']);
        $march = ['monthly_year' => 2024, 'monthly_month' => 3];
        $this->assertSame(4, $service->setTerm('monthly', $march)->getData()['raw']['total']['time']);
    }

    public function testShippingDateOnScreenAndInCsv(): void
    {
        [$Order] = $this->createOrderByCustomer(1);
        $Order->setOrderDate(new \DateTime('2024-03-20'));
        $Order->setPaymentTotal('1234');
        $Order->getShippings()->first()->setShippingDate(new \DateTime('2024-04-02 23:59:59'));
        $this->entityManager->flush();
        $this->entityManager->clear();

        $crawler = $this->client->request('POST', $this->generateUrl('sales_report_admin_term'), [
            'sales_report' => [
                'term_type' => 'term',
                'term_start' => '2024-04-01',
                'term_end' => '2024-04-02',
                'unit' => 'byDay',
                'date_basis' => 'shipping',
                '_token' => 'dummy',
            ],
        ]);
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $this->assertCount(1, $crawler->filter('#sales_report_date_basis option[value="shipping"][selected]'));
        $this->assertSame('1234', $crawler->filter('tbody tr')->eq(1)->filter('td.price-format span')->first()->text());

        $this->client->request('POST', $this->generateUrl('sales_report_admin_export', ['type' => 'term']));
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $this->assertMatchesRegularExpression('/2024-04-02.*1234/', $this->client->getInternalResponse()->getContent());
    }
}
