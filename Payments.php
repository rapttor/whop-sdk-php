<?php

declare(strict_types=1);

namespace Rapttor\WhopSdk\Resources;

use Rapttor\WhopSdk\Http\Page;

/**
 * Payments resource.
 *
 * @see https://docs.whop.com/api-reference/payments
 */
final class Payments extends AbstractResource
{
    /**
     * List all payments for a company.
     *
     * @param array{
     *     company_id: string,
     *     per_page?: int,
     *     after?: string,
     *     before?: string,
     * } $params
     * @return Page<array<string, mixed>>
     */
    public function list(array $params = []): Page
    {
        $companyId = $this->requireParam($params, 'company_id');
        $query     = $this->stripParams($params, ['company_id']);

        $response = $this->client->get("/v5/company/{$companyId}/payments", $query);

        return $this->buildPage($response, $params);
    }

    /**
     * Retrieve a single payment.
     *
     * @return array<string, mixed>
     */
    public function retrieve(string $paymentId, string $companyId): array
    {
        return $this->client->get("/v5/company/{$companyId}/payments/{$paymentId}");
    }
}
