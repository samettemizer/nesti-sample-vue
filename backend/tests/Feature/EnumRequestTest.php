<?php

namespace Tests\Feature;

use App\Domains\Members\Http\Requests\MemberQueryRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnumRequestTest extends TestCase
{
    #[DataProvider('validFilters')]
    public function test_enum_filters_preserve_legacy_ids_and_case_insensitive_names(mixed $resident, mixed $balance, string $expectedResident, string $expectedBalance): void
    {
        $request = $this->request(['RESIDENTTYPE' => $resident, 'BALANCESTATUS' => $balance]);
        $request->validateResolved();

        $this->assertSame($expectedResident, $request->validated('residentType'));
        $this->assertSame($expectedBalance, $request->validated('balanceStatus'));
    }

    public static function validFilters(): array
    {
        return [
            'zero balance ID' => [2, 0, 'Tenant', 'Balanced'],
            'case insensitive names' => ['oWnEr', 'iNdEbT', 'Owner', 'InDebt'],
            'numeric strings' => ['1', '2', 'Owner', 'InCredit'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_enum_filters_return_validation_problem_details(mixed $value): void
    {
        try {
            $this->request(['balanceStatus' => $value])->validateResolved();
            $this->fail('Invalid balance filter was accepted.');
        } catch (HttpResponseException $error) {
            $response = $error->getResponse();
            $this->assertSame(400, $response->getStatusCode());
            $body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(400, $body['status']);
            $this->assertArrayHasKey('BalanceStatus', $body['errors']);
        }
    }

    public static function invalidFilters(): array
    {
        return [
            'unknown ID' => [99],
            'unknown name' => ['Unknown'],
            'boolean' => [true],
            'array' => [['InDebt']],
        ];
    }

    private function request(array $input): MemberQueryRequest
    {
        $request = MemberQueryRequest::create('/members', 'GET', $input + [
            'apartmentId' => '019a1234-5678-7000-8000-000000000001',
        ]);
        $request->setContainer($this->app);
        $request->setRedirector($this->app['redirect']);

        return $request;
    }
}
