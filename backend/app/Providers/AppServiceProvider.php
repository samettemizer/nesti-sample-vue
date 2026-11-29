<?php

namespace App\Providers;

use App\Domains\Apartments\Enums\HeatingType;
use App\Domains\Members\Enums\ResidentType;
use App\Domains\Transactions\Enums\BalanceStatus;
use App\Domains\Transactions\Enums\ExpenseType;
use App\Domains\Transactions\Enums\TransactionDirection;
use Dedoc\Scramble\AbstractOpenApiVisitor;
use Dedoc\Scramble\OpenApiTraverser;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\Header;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\SecurityRequirement;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Dedoc\Scramble\Support\RouteInfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        Model::preventLazyLoading($this->app->environment(['local', 'testing']));

        Scramble::routes(static fn (Route $route): bool => $route->uri() === 'test' || (bool) preg_match(
            '#^(auth|panel-users|roles|apartments|members|transactions|announcements)(/|$)#',
            $route->uri(),
        ));

        Scramble::configure()->withOperationTransformers(function (Operation $operation, RouteInfo $routeInfo): void {
            $uri = $routeInfo->route->uri();
            $public = in_array($uri, ['auth/login', 'auth/refresh-token'], true);
            $operation->security = $public ? [] : [
                new SecurityRequirement(['Bearer' => []]),
            ];

            // The application returns ProblemDetails, not Laravel's default validation envelope.
            $operation->responses = array_values(array_filter(
                $operation->responses ?? [],
                static function (Response|Reference $response): bool {
                    $response = $response instanceof Reference ? $response->resolve() : $response;

                    return (int) $response->code < 400;
                },
            ));
            $statuses = [400 => 'Validation or request error', 401 => 'Authentication failed', 500 => 'Unexpected error'];
            if (! $public) {
                $statuses += [403 => 'Access denied', 404 => 'Record not found'];
            }
            if ($operation->method !== 'get') {
                $statuses += [409 => 'Record conflict', 422 => 'Business rule violation'];
            }
            foreach ($statuses as $status => $description) {
                $operation->addResponse(Response::make($status)
                    ->setDescription($description)
                    ->setContent('application/json', $this->problemSchema($status === 400)));
            }
            foreach ($operation->responses as $response) {
                if ($response instanceof Response && (int) $response->code === 201) {
                    $response->addHeader('Location', new Header(
                        description: 'Relative URI of the created record; a GET operation is not guaranteed.',
                        required: true,
                        schema: Schema::fromType((new StringType)->format('uri-reference')),
                    ));
                }
            }
            if ($uri === 'members/export') {
                $operation->responses = array_values(array_filter(
                    $operation->responses,
                    static fn ($response): bool => ! $response instanceof Response || (int) $response->code !== 200,
                ));
                $binary = Schema::fromType((new StringType)->format('binary'));
                $operation->addResponse(Response::make(200)
                    ->setDescription('Up to 5000 members; format=xlsx (default) or format=pdf.')
                    ->setContent('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $binary)
                    ->setContent('application/pdf', $binary)
                    ->addHeader('Content-Disposition', new Header(
                        required: true,
                        schema: Schema::fromType(new StringType),
                        example: 'attachment; filename="members.xlsx"',
                    )));
            }
        });

        Scramble::afterOpenApiGenerated(static function (OpenApi $api): void {
            $api->components->addSecurityScheme('Bearer', SecurityScheme::http('bearer', 'Sanctum')
                ->setDescription('Laravel Sanctum access token; accessToken from the POST /auth/login or /auth/refresh-token response.'));

            // PHPDoc array shapes retain DTO nesting; enrich serialized scalar conventions only.
            (new OpenApiTraverser([new class extends AbstractOpenApiVisitor
            {
                public function enter(mixed $object, array $path = []): void
                {
                    if (! $object instanceof ObjectType) {
                        return;
                    }
                    foreach ($object->properties as $name => $type) {
                        if (! $type instanceof StringType) {
                            continue;
                        }
                        if (in_array($name, ['transactionDate', 'dueDate', 'earliestDueDate', 'publishedOn', 'expiresOn'], true)) {
                            $type->format('date');
                        } elseif (in_array($name, ['createdAt', 'updatedAt', 'recordedAt', 'accessTokenExpiresAt', 'refreshTokenExpiresAt'], true)) {
                            $type->format('date-time');
                        } elseif ($name === 'id' || str_ends_with($name, 'Id')) {
                            $type->format('uuid');
                        }
                        $enum = match ($name) {
                            'heatingType' => HeatingType::cases(),
                            'residentType' => ResidentType::cases(),
                            'expenseType' => ExpenseType::cases(),
                            'direction' => TransactionDirection::cases(),
                            'balanceStatus' => BalanceStatus::cases(),
                            default => [],
                        };
                        if ($enum !== []) {
                            $type->enum(array_column($enum, 'value'));
                        }
                    }
                }
            }]))->traverse($api);
        });
    }

    private function problemSchema(bool $validation): Schema
    {
        $problem = (new ObjectType)
            ->addProperty('type', (new StringType)->format('uri'))
            ->addProperty('title', new StringType)
            ->addProperty('status', new IntegerType)
            ->addProperty('detail', new StringType)
            ->addProperty('code', new StringType)
            ->addProperty('instance', new StringType)
            ->addProperty('traceId', new StringType)
            ->setRequired(['type', 'title', 'status', 'instance', 'traceId']);
        if ($validation) {
            $problem->addProperty('errors', (new ObjectType)
                ->setDescription('PascalCase field names and English validation messages.')
                ->additionalProperties((new ArrayType)->setItems(new StringType)));
        }

        return Schema::fromType($problem);
    }
}
