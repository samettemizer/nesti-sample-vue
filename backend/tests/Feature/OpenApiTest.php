<?php

namespace Tests\Feature;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Tests\TestCase;

class OpenApiTest extends TestCase
{
    public function test_generated_document_preserves_the_root_api_contract(): void
    {
        Scramble::throwOnError();
        try {
            $document = app(Generator::class)();
        } finally {
            Scramble::throwOnError(false);
        }

        $this->assertSame('http://localhost:8000', $document['servers'][0]['url']);
        $this->assertSame('bearer', $document['components']['securitySchemes']['Bearer']['scheme']);
        $this->assertSame('Sanctum', $document['components']['securitySchemes']['Bearer']['bearerFormat']);
        $this->assertArrayNotHasKey('ApiKey', $document['components']['securitySchemes']);
        $export = json_decode(file_get_contents(base_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($document['components']['securitySchemes'], $export['components']['securitySchemes']);
        $count = 0;
        foreach ($document['paths'] as $path => $methods) {
            $this->assertDoesNotMatchRegularExpression('#^/(api|docs|health)(/|$)#', $path);
            foreach ($methods as $method => $operation) {
                if (! in_array($method, ['get', 'post', 'put', 'delete', 'patch'], true)) {
                    continue;
                }
                $count++;
                $expected = in_array($path, ['/auth/login', '/auth/refresh-token'], true)
                    ? [] : [['Bearer' => []]];
                $this->assertSame($expected, $operation['security'], $method.' '.$path);
                $problem = $operation['responses'][400]['content']['application/json']['schema'];
                $this->assertSame('object', $problem['properties']['errors']['type']);
                $this->assertSame('array', $problem['properties']['errors']['additionalProperties']['type']);
                if ($method === 'get') {
                    $this->assertArrayNotHasKey(422, $operation['responses'], $method.' '.$path);
                } else {
                    $business = $operation['responses'][422];
                    $this->assertSame('Business rule violation', $business['description']);
                    $this->assertArrayNotHasKey('errors', $business['content']['application/json']['schema']['properties']);
                }
                $success = $operation['responses'][201] ?? $operation['responses'][200] ?? null;
                $this->assertNotNull($success, $method.' '.$path);
                if (isset($operation['responses'][201])) {
                    $this->assertTrue($success['headers']['Location']['required']);
                }
                if ($path !== '/members/export') {
                    $schema = $this->resolve($document, $success['content']['application/json']['schema']);
                    $this->assertContains($schema['type'] ?? null, ['array', 'object'], $method.' '.$path);
                    $this->assertNotEmpty($schema['properties'] ?? $schema['items'] ?? [], $method.' '.$path);
                }
            }
        }
        $this->assertSame(31, $count);

        $members = $this->resolve($document, $document['paths']['/members']['get']['responses'][200]['content']['application/json']['schema']);
        $this->assertSame('number', $members['properties']['totalDebt']['type']);
        $page = $this->resolve($document, $members['properties']['page']);
        $row = $this->resolve($document, $page['properties']['items']['items']);
        $this->assertSame('number', $row['properties']['balance']['type']);
        $this->assertSame('date', $row['properties']['earliestDueDate']['format']);
        $this->assertEqualsCanonicalizing(['Owner', 'Tenant'], $row['properties']['residentType']['enum']);
        $this->assertNotContains('earliestDueDate', $row['required']);

        $created = $this->resolve($document, $document['paths']['/members']['post']['responses'][201]['content']['application/json']['schema']);
        $this->assertSame('date-time', $created['properties']['createdAt']['format']);
        $this->assertSame('uuid', $created['properties']['id']['format']);
        $export = $document['paths']['/members/export']['get']['responses'][200];
        foreach (['application/pdf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'] as $mime) {
            $this->assertSame('binary', $export['content'][$mime]['schema']['format']);
        }
        $this->assertTrue($export['headers']['Content-Disposition']['required']);
    }

    public function test_package_discovers_every_real_domain_repository(): void
    {
        foreach (['Apartments', 'Authentication', 'Announcements', 'Members', 'PanelUsers', 'Transactions'] as $domain) {
            $contract = "App\\Domains\\{$domain}\\RepositoryContract\\{$domain}Repository";
            $concrete = "App\\Domains\\{$domain}\\Repository\\{$domain}Eloquent";
            $this->assertTrue(app()->bound($contract), $contract);
            $this->assertInstanceOf($concrete, app($contract));
        }
    }

    private function resolve(array $document, array $schema): array
    {
        while (isset($schema['$ref'])) {
            $reference = $schema['$ref'];
            $schema = $document;
            foreach (explode('/', substr($reference, 2)) as $segment) {
                $schema = $schema[str_replace(['~1', '~0'], ['/', '~'], $segment)];
            }
        }

        return $schema;
    }
}
