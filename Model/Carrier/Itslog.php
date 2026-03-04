<?php

namespace Digitrus\ItslogShipping\Model\Carrier;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use Psr\Log\LoggerInterface;

class Itslog extends AbstractCarrier implements CarrierInterface
{
    protected $_code = 'itslogshipping';

    private ResultFactory $rateResultFactory;
    private MethodFactory $rateMethodFactory;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        ResultFactory $rateResultFactory,
        MethodFactory $rateMethodFactory,
        array $data = []
    ) {
        $this->rateResultFactory = $rateResultFactory;
        $this->rateMethodFactory = $rateMethodFactory;
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }

    public function getAllowedMethods(): array
    {
        return ['itslogshipping' => $this->getConfigData('name')];
    }

    public function collectRates(RateRequest $request)
    {
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        $apiToken = $this->getConfigData('api_token');
        $apiUrl = 'https://api.itslog.com.br';

        if (!$apiToken) {
            $this->_logger->warning('ItsLog Shipping: API token not configured');
            return false;
        }

        $postcode = preg_replace('/\D/', '', $request->getDestPostcode() ?? '');
        if (strlen($postcode) !== 8) {
            return $this->getErrorResult();
        }

        // Calculate total weight, dimensions and value from cart items
        $totalWeight = (float) $request->getPackageWeight();
        $totalValue = (float) $request->getPackageValue();
        $maxHeight = 0;
        $maxWidth = 0;
        $maxLength = 0;

        if ($request->getAllItems()) {
            foreach ($request->getAllItems() as $item) {
                if ($item->getParentItem()) {
                    continue;
                }
                $qty = (float) $item->getQty();
                $product = $item->getProduct();
                if ($product) {
                    $h = (float) $product->getData('ts_dimensions_height');
                    $w = (float) $product->getData('ts_dimensions_width');
                    $l = (float) $product->getData('ts_dimensions_length');
                    // Use standard Magento dimension attributes as fallback
                    if (!$h) $h = (float) $product->getData('height');
                    if (!$w) $w = (float) $product->getData('width');
                    if (!$l) $l = (float) $product->getData('length');
                    $maxHeight = max($maxHeight, $h);
                    $maxWidth = max($maxWidth, $w);
                    $maxLength = max($maxLength, $l);
                }
            }
        }

        $payload = [
            'cep' => $postcode,
            'peso' => $totalWeight > 0 ? $totalWeight : 0.3,
        ];

        if ($maxHeight > 0) $payload['altura'] = $maxHeight;
        if ($maxWidth > 0) $payload['largura'] = $maxWidth;
        if ($maxLength > 0) $payload['comprimento'] = $maxLength;
        if ($totalValue > 0) $payload['valor_nf'] = $totalValue;

        $destRegion = $request->getDestRegionCode();
        if ($destRegion) {
            $payload['uf_destino'] = $destRegion;
        }

        try {
            $response = $this->callApi($apiUrl . '/v1/freight/calculate', $apiToken, $payload);
        } catch (\Exception $e) {
            $this->_logger->error('ItsLog Shipping API error: ' . $e->getMessage());
            return $this->getErrorResult();
        }

        if (!$response || isset($response['error'])) {
            $this->_logger->info('ItsLog Shipping: no freight found', [
                'cep' => $postcode,
                'error' => $response['error'] ?? 'empty response',
            ]);
            return $this->getErrorResult();
        }

        $result = $this->rateResultFactory->create();

        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->getConfigData('title'));
        $method->setMethod('standard');

        $transportadora = $response['transportadora'] ?? 'ItsLog';
        $prazoMin = $response['prazo_min'] ?? null;
        $prazoMax = $response['prazo_max'] ?? null;

        if ($prazoMin && $prazoMax) {
            $methodTitle = sprintf('%s - %d a %d dias úteis', $transportadora, $prazoMin, $prazoMax);
        } elseif ($prazoMin) {
            $methodTitle = sprintf('%s - %d dias úteis', $transportadora, $prazoMin);
        } else {
            $methodTitle = $transportadora;
        }

        $method->setMethodTitle($methodTitle);

        $price = (float) ($response['preco_total'] ?? 0);
        $method->setPrice($price);
        $method->setCost($price);

        $result->append($method);

        return $result;
    }

    private function callApi(string $url, string $apiToken, array $payload): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'X-API-Key: ' . $apiToken,
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException('cURL error: ' . $error);
        }

        if ($httpCode !== 200) {
            $decoded = json_decode($response, true);
            $errorMsg = $decoded['error'] ?? "HTTP $httpCode";
            throw new \RuntimeException('API error: ' . $errorMsg);
        }

        return json_decode($response, true);
    }

    private function getErrorResult()
    {
        if ($this->getConfigFlag('showmethod')) {
            $error = $this->_rateErrorFactory->create();
            $error->setCarrier($this->_code);
            $error->setCarrierTitle($this->getConfigData('title'));
            $error->setErrorMessage($this->getConfigData('specificerrmsg'));
            return $error;
        }

        return false;
    }
}
