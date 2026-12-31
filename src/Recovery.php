<?php
declare(strict_types=1);

use GuzzleHttp\Client;
use PhpCfdi\SatWsDescargaMasiva\PackageReader\CfdiPackageReader;
use PhpCfdi\SatWsDescargaMasiva\RequestBuilder\FielRequestBuilder\Fiel;
use PhpCfdi\SatWsDescargaMasiva\RequestBuilder\FielRequestBuilder\FielRequestBuilder;
use PhpCfdi\SatWsDescargaMasiva\Service;
use PhpCfdi\SatWsDescargaMasiva\Services\Query\QueryParameters;
use PhpCfdi\SatWsDescargaMasiva\Shared\RequestType;
use PhpCfdi\SatWsDescargaMasiva\Shared\Uuid;
use PhpCfdi\SatWsDescargaMasiva\WebClient\GuzzleWebClient;

/** El servicio de descarga es asíncrono. Conservamos solo el folio de solicitud entre consultas. */
final class Recovery
{
    private Service $service;

    public function __construct(#[SensitiveParameter] string $cert, #[SensitiveParameter] string $key,
        #[SensitiveParameter] string $password, array $invoice)
    {
        try {
            $fiel = Fiel::create($cert, $key, $password);
        } catch (Throwable) {
            throw new DomainException('Revisa el certificado, la llave y la contraseña de la e.firma.');
        }
        if (!$fiel->isValid()) {
            throw new DomainException('Se necesita una e.firma vigente del emisor o receptor.');
        }
        if (!in_array($fiel->getRfc(), [$invoice['issuer'], $invoice['receiver']], true)) {
            throw new DomainException('El RFC de la e.firma no corresponde al emisor ni al receptor.');
        }
        $config = ['connect_timeout' => 6, 'timeout' => 20, 'allow_redirects' => false];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $config['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }
        $this->service = new Service(new FielRequestBuilder($fiel), new GuzzleWebClient(new Client($config)));
    }

    public function request(string $uuid): string
    {
        $query = QueryParameters::create()->withUuid(Uuid::create($uuid))->withRequestType(RequestType::xml());
        $result = $this->service->query($query);
        if (!$result->getStatus()->isAccepted() || $result->getRequestId() === '') {
            throw new DomainException('El SAT no aceptó la solicitud. Código ' . $result->getStatus()->getCode() . '.');
        }
        return $result->getRequestId();
    }

    /** Devuelve null mientras el SAT prepara el paquete y el XML original cuando esté disponible. */
    public function retrieve(string $requestId, string $uuid): ?string
    {
        $result = $this->service->verify($requestId);
        if (!$result->getStatus()->isAccepted()) {
            throw new DomainException('No se pudo revisar la solicitud. Código ' . $result->getStatus()->getCode() . '.');
        }
        $status = $result->getStatusRequest();
        if ($status->isInProgress() || $status->isAccepted()) {
            return null;
        }
        if (!$status->isFinished() || !$result->getCodeRequest()->isAccepted()) {
            throw new DomainException('Solicitud sin XML disponible. Estado ' . $status->getMessage()
                . ', código ' . $result->getCodeRequest()->getValue() . '.');
        }
        foreach ($result->getPackagesIds() as $package) {
            $download = $this->service->download($package);
            if (!$download->getStatus()->isAccepted()) {
                throw new DomainException('Descarga no disponible. Código ' . $download->getStatus()->getCode() . '.');
            }
            $reader = CfdiPackageReader::createFromContents($download->getPackageContent());
            foreach ($reader->cfdis() as $id => $xml) {
                if (strcasecmp($id, $uuid) === 0) {
                    return $xml;
                }
            }
        }
        throw new DomainException('El SAT terminó la solicitud sin entregar el folio indicado.');
    }
}
