<?php

namespace Tests\Feature;

use App\Http\Controllers\ControllerStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Mockery;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Tests\TestCase;

class ExceptionLoggingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        config(['app.debug' => false]);
    }

    public function test_uncaught_errors_are_logged_with_exception_and_route_but_without_request_payload(): void
    {
        $exception = new RuntimeException('Unexpected failure');
        Route::post('/_logging/unhandled/{id}', fn () => throw $exception)->name('logging.unhandled');
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('Unexpected failure', Mockery::on(
            fn (array $context) => $context['exception'] === $exception
                && $context['route'] === 'logging.unhandled'
                && $context['http_method'] === 'POST'
                && $context['resource_id'] === '42'
                && ! str_contains(json_encode(array_diff_key($context, ['exception' => true])), 'secret-value')
        ));

        $this->postJson('/_logging/unhandled/42?token=secret-value', ['password' => 'secret-value'])
            ->assertStatus(500);
    }

    public function test_caught_report_failure_is_logged_before_returning_user_friendly_response(): void
    {
        $exception = new RuntimeException('Report query failed');
        Route::get('/_logging/caught', [ControllerStok::class, 'getLabaRugi'])->name('logging.caught');
        DB::shouldReceive('table')->once()->with('transaksi')->andThrow($exception);
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('Report query failed', Mockery::on(
            fn (array $context) => $context['exception'] === $exception
                && $context['route'] === 'logging.caught'
                && $context['action'] === ControllerStok::class.'@getLabaRugi'
        ));

        $this->get('/_logging/caught')->assertRedirect()->assertSessionHasErrors();
    }

    public function test_same_exception_is_not_logged_twice(): void
    {
        $exception = new RuntimeException('Single failure');
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldReceive('error')->once()->with('Single failure', Mockery::type('array'));
        Route::get('/_logging/repeated', function () use ($exception) {
            report($exception);
            report($exception);

            return response()->json(['ok' => true]);
        });

        $this->getJson('/_logging/repeated')->assertOk();
    }

    public function test_validation_failures_do_not_fill_error_logs(): void
    {
        $logger = $this->mock(LoggerInterface::class);
        $logger->shouldNotReceive('error');
        Route::post('/_logging/validation', fn () => throw ValidationException::withMessages(['jumlah' => 'Jumlah tidak valid.']));

        $this->postJson('/_logging/validation')->assertUnprocessable()->assertJsonValidationErrors('jumlah');
    }
}
