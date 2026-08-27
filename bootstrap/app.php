<?php

use App\Constants\Messages\ExceptionMessage;
use App\Http\Middleware\EnsurePermission;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'permission' => EnsurePermission::class,
        ]);
        $middleware->api(prepend: [
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::TOO_MANY_REQUESTS,
                    'errors' => [],
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::VALIDATION_FAILED,
                    'errors' => $e->errors(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::UNAUTHENTICATED,
                    'errors' => [],
                ], Response::HTTP_UNAUTHORIZED);
            }
        });

        $exceptions->render(function (AccessDeniedHttpException|AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::ACCESS_DENIED,
                    'errors' => [],
                ], Response::HTTP_FORBIDDEN);
            }
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $statusCode = $e->getStatusCode();

                $message = match ($statusCode) {
                    Response::HTTP_FORBIDDEN => ExceptionMessage::ACCESS_DENIED,
                    Response::HTTP_NOT_FOUND => ExceptionMessage::RESOURCE_NOT_FOUND,
                    Response::HTTP_METHOD_NOT_ALLOWED => ExceptionMessage::METHOD_NOT_ALLOWED,
                    Response::HTTP_TOO_MANY_REQUESTS => ExceptionMessage::TOO_MANY_REQUESTS,
                    default => $e->getMessage() ?: ExceptionMessage::UNEXPECTED_SERVER_ERROR,
                };

                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'errors' => [],
                ], $statusCode);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::RESOURCE_NOT_FOUND,
                    'errors' => [],
                ], Response::HTTP_NOT_FOUND);
            }
        });

        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::METHOD_NOT_ALLOWED,
                    'errors' => [],
                ], Response::HTTP_METHOD_NOT_ALLOWED);
            }
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => ExceptionMessage::UNEXPECTED_SERVER_ERROR,
                    'errors' => [],
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
        });
    })->create();
