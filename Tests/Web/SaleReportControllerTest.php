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

use Eccube\Entity\TaxRule;
use Eccube\Repository\TaxRuleRepository;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Class SaleReportControllerTest.
 */
class SaleReportControllerTest extends SaleReportCommon
{
    /** @var TaxRuleRepository */
    protected $taxRuleRepository;

    public function setUp(): void
    {
        parent::setUp();
        $this->deleteAllRows(['dtb_order_item']);
        $this->deleteAllRows(['dtb_shipping']);
        $this->deleteAllRows(['dtb_order']);
        $this->taxRuleRepository = $this->entityManager->getRepository(TaxRule::class);
    }

    /**
     * test routing admin sale report.
     *
     * @param string $type
     * @param string $expected
     */
    #[DataProvider('dataRoutingProvider')]
    public function testRouting(string $type, string $expected): void
    {
        $crawler = $this->client->request('GET', $this->generateUrl('sales_report_admin'.$type));
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $this->assertStringContainsString($expected, $crawler->html());
    }

    /**
     * test display today as default.
     *
     * @param string $type
     */
    #[DataProvider('dataRoutingProvider')]
    public function testDisplayTodayAsDefault(string $type): void
    {
        $current = new \DateTime();
        $crawler = $this->client->request('GET', $this->generateUrl('sales_report_admin'.$type));
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $this->assertStringContainsString($current->format('Y-m-d'), $crawler->html());
    }

    /**
     * data routing provider.
     *
     * @return array<int, array<int, string>>
     */
    public static function dataRoutingProvider(): array
    {
        return [
            ['_term', '期間別集計'],
            ['_product', '商品別集計'],
            ['_age', '年代別集計'],
        ];
    }

    /**
     * test sale report all type.
     *
     * @param string $type
     * @param string $termType
     * @param string|null $unit
     * @param string $expected
     */
    #[DataProvider('dataReportProvider')]
    public function testSaleReportAll(string $type, string $termType, ?string $unit, string $expected): void
    {
        $this->createOrderByCustomer(5);

        $current = new \DateTime();
        $arrSearch = [
            'term_type' => $termType,
            '_token' => 'dummy',
        ];
        if ($type == '' || $type == '_term') {
            $arrSearch['unit'] = $unit;
        }

        if ($termType == 'monthly') {
            $arrSearch['monthly_year'] = $current->format('Y');
            $arrSearch['monthly_month'] = $current->format('n');
        } else {
            $arrSearch['term_start'] = $current->modify('-15 days')->format('Y-m-d');
            $arrSearch['term_end'] = $current->modify('+15 days')->format('Y-m-d');
        }
        $crawler = $this->client->request('POST', $this->generateUrl('sales_report_admin'.$type), ['sales_report' => $arrSearch]);
        $this->assertStringContainsString($expected, $crawler->html());

        // Test display csv download button
        $this->assertStringContainsString('CSVダウンロード', $crawler->html());
    }

    /**
     * test product report sort by order money.
     *
     * @param string $type
     * @param string $termType
     */
    #[DataProvider('dataProductReportProvider')]
    public function testProductReportSortByOrderMoney(string $type, string $termType): void
    {
        $i = 0;
        $j = 0;
        $orderMoney = [];
        $flag = false;
        $this->createOrderByCustomer(5);
        $current = new \DateTime();
        $arrSearch = [
            'term_type' => $termType,
            '_token' => 'dummy',
        ];

        if ($termType == 'monthly') {
            $arrSearch['monthly_year'] = $current->format('Y');
            $arrSearch['monthly_month'] = $current->format('n');
        } else {
            $arrSearch['term_start'] = $current->modify('-15 days')->format('Y-m-d');
            $arrSearch['term_end'] = $current->modify('+15 days')->format('Y-m-d');
        }
        $crawler = $this->client->request('POST', $this->generateUrl('sales_report_admin'.$type), ['sales_report' => $arrSearch]);
        $moneyElement = $crawler->filter('tr .d-none');
        // get only total money. don't get product price
        foreach ($moneyElement as $domElement) {
            if ($i % 2 != 0) {
                $orderMoney[$j] = $domElement->nodeValue;
                ++$j;
            }
            ++$i;
        }
        // check array is order by desc or not
        for ($i = 0; $i < (sizeof($orderMoney) - 1); ++$i) {
            if ($orderMoney[$i] >= $orderMoney[$i + 1]) {
                $flag = true;
            } else {
                $flag = false;
            }
        }
        $this->assertTrue($flag);
    }

    /**
     * test product delete for all pattern.
     *
     * @param string $type
     * @param string $termType
     * @param string|null $unit
     * @param string $expected
     */
    #[DataProvider('dataReportProvider')]
    public function testProductDelete(string $type, string $termType, ?string $unit, string $expected): void
    {
        $this->createOrderByCustomer(5);

        $current = new \DateTime();
        $arrSearch = [
            'term_type' => $termType,
            '_token' => 'dummy',
        ];

        if ($type == '' || $type == '_term') {
            $arrSearch['unit'] = $unit;
        }

        if ($termType == 'monthly') {
            $arrSearch['monthly_year'] = $current->format('Y');
            $arrSearch['monthly_month'] = $current->format('n');
        } else {
            $arrSearch['term_start'] = $current->modify('-15 days')->format('Y-m-d');
            $arrSearch['term_end'] = $current->modify('+15 days')->format('Y-m-d');
        }
        $crawler = $this->client->request('POST', $this->generateUrl('sales_report_admin'.$type), ['sales_report' => $arrSearch]);
        $this->assertStringContainsString($expected, $crawler->html());
    }

    /**
     * test change order detail.
     *
     * @param string $type
     * @param string $termType
     */
    #[DataProvider('dataProductReportProvider')]
    public function testChangeOrderDetail(string $type, string $termType): void
    {
        $i = 0;
        $orderMoney = 0;
        $current = new \DateTime();
        $arrOrder = $this->createOrderByCustomer(5);
        $TaxRule = $this->taxRuleRepository->getByRule();
        $this->changeOrderDetail($arrOrder, $TaxRule);
        $arrSearch = [
            'term_type' => $termType,
            '_token' => 'dummy',
        ];

        if ($termType == 'monthly') {
            $arrSearch['monthly_year'] = $current->format('Y');
            $arrSearch['monthly_month'] = $current->format('n');
        } else {
            $arrSearch['term_start'] = $current->modify('-15 days')->format('Y-m-d');
            $arrSearch['term_end'] = $current->modify('+15 days')->format('Y-m-d');
        }
        $crawler = $this->client->request('POST', $this->generateUrl('sales_report_admin'.$type), ['sales_report' => $arrSearch]);
        $moneyElement = $crawler->filter('tr .d-none');
        // get only total money. don't get product price
        foreach ($moneyElement as $domElement) {
            $orderMoney += $domElement->nodeValue;
            ++$i;
        }

        $tax = (float) $TaxRule->getTaxRate() / 100;
        // verify() は assertSame（厳格比較）のため int/float 型を揃える。金額（円）は整数値。
        $this->expected = (int) round(500 * 5 * (1 + $tax));
        $this->actual = (int) $orderMoney;
        $this->verify();
    }

    /**
     * 画面をまたぐ操作で期間別 CSV の出力が失敗しないことのテスト.
     *
     * 商品別/年代別の画面は集計単位 (unit) のフォーム項目を持たないため、
     * 3 画面で共通のセッションキーに unit を含まない検索条件が保存される。
     * その状態で期間別の CSV を出力しても集計単位の既定値で処理が続くことを確認する。
     */
    public function testExportTermAfterOtherReport(): void
    {
        $this->createOrderByCustomer(5);
        $current = new \DateTime();

        // 商品別集計を実行し、unit を含まない検索条件をセッションに保存させる
        $this->client->request('POST', $this->generateUrl('sales_report_admin_product'), [
            'sales_report' => [
                'term_type' => 'term',
                'term_start' => (clone $current)->modify('-15 days')->format('Y-m-d'),
                'term_end' => (clone $current)->modify('+15 days')->format('Y-m-d'),
                '_token' => 'dummy',
            ],
        ]);
        $this->assertTrue($this->client->getResponse()->isSuccessful());

        // 続けて期間別の CSV をダウンロードする
        $this->client->request('POST', $this->generateUrl('sales_report_admin_export', ['type' => 'term']));
        $this->assertTrue($this->client->getResponse()->isSuccessful());
    }

    /**
     * data report provider.
     *
     * @return array<int, array<int, mixed>>
     */
    public static function dataReportProvider(): array
    {
        return [
            ['_term', 'monthly', 'byDay', '購入平均'],
            ['_term', 'monthly', 'byMonth', '購入平均'],
            ['_term', 'monthly', 'byWeekDay', '購入平均'],
            ['_term', 'monthly', 'byHour', '購入平均'],
            ['_term', 'term', 'byDay', '購入平均'],
            ['_term', 'term', 'byMonth', '購入平均'],
            ['_term', 'term', 'byWeekDay', '購入平均'],
            ['_term', 'term', 'byHour', '購入平均'],
            ['_product', 'monthly', null, '商品名'],
            ['_product', 'term', null, '商品名'],
            ['_age', 'monthly', null, '購入平均'],
            ['_age', 'term', null, '購入平均'],
        ];
    }

    /**
     * product report data provider.
     *
     * @return array<int, array<int, string>>
     */
    public static function dataProductReportProvider(): array
    {
        return [
            ['_product', 'monthly'],
            ['_product', 'term'],
        ];
    }

    public function testOneDayWeekdayReportAlsoExportsTheWholeWeek(): void
    {
        [$Order] = $this->createOrderByCustomer(1);
        $Order->setOrderDate(new \DateTime('2024-04-01 00:00:00'));
        $Order->setPaymentTotal('9876');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $this->client->request('POST', $this->generateUrl('sales_report_admin_term'), [
            'sales_report' => [
                'term_type' => 'term',
                'term_start' => '2024-04-01',
                'term_end' => '2024-04-01',
                'unit' => 'byWeekDay',
                '_token' => 'dummy',
            ],
        ]);
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $this->client->request('POST', $this->generateUrl('sales_report_admin_export', ['type' => 'term']));
        $this->assertTrue($this->client->getResponse()->isSuccessful());
        $csv = $this->client->getInternalResponse()->getContent();
        $this->assertMatchesRegularExpression('/Mon.*9876/', $csv);
        $this->assertMatchesRegularExpression('/Sun.*0/', $csv);
        $this->assertMatchesRegularExpression('/Sat.*0/', $csv);
    }
}
