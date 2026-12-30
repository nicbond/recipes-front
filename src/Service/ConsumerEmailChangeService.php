<?php

namespace App\Service;

use App\Exception\ApiUnauthorizedException;
use App\Model\User\EmailChange;
use App\Security\User\ApiUser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final readonly class ConsumerEmailChangeService
{
    private const EMAIL_CHANGE_PATH = '/me/email';

    public function __construct(private ApiService $apiService)
    {
    }

    /**
     * Requests an email address change for the logged-in consumer.
     *
     * Only a 204 No Content response confirms that the request has been accepted.
     *
     * @return list<array{propertyPath: string, message: string}> validation errors, empty on success
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     * @throws \UnexpectedValueException
     */
    public function requestEmailChange(ApiUser $apiUser, EmailChange $emailChange): array
    {
        $response = $this->apiService->request(
            'PATCH',
            self::EMAIL_CHANGE_PATH,
            [
                'headers' => [
                    'Content-Type' => 'application/merge-patch+json',
                ],
                'json' => [
                    'newEmail' => $emailChange->getNewEmail(),
                    'currentPassword' => $emailChange->getCurrentPassword(),
                ],
            ],
            $apiUser->getToken(),
        );

        $statusCode = $response->getStatusCode();

        if (Response::HTTP_NO_CONTENT === $statusCode) {
            return [];
        }

        if (Response::HTTP_UNPROCESSABLE_ENTITY === $statusCode) {
            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);

            return $this->extractValidationErrors($payload);
        }

        if (Response::HTTP_BAD_REQUEST === $statusCode) {
            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);

            return [[
                'propertyPath' => 'currentPassword',
                'message' => $this->extractErrorDetail($payload),
            ]];
        }

        if (Response::HTTP_CONFLICT === $statusCode) {
            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);

            return [[
                'propertyPath' => 'newEmail',
                'message' => $this->extractErrorDetail($payload),
            ]];
        }

        // Throws on any other 4xx/5xx status.
        $response->getContent();

        // Any remaining status (for example 200) is not the contract: never report a success.
        throw new \UnexpectedValueException(sprintf('Unexpected API response status code: %d.', $statusCode));
    }

    /**
     * Extracts validation errors from an API response.
     *
     * @param array<string, mixed> $payload
     *
     * @return list<array{propertyPath: string, message: string}>
     *
     * @throws \UnexpectedValueException
     */
    private function extractValidationErrors(array $payload): array
    {
        $violations = $payload['violations'] ?? null;

        if (!is_array($violations)) {
            throw new \UnexpectedValueException('La réponse de validation de l’API est invalide.');
        }

        $errors = [];

        foreach ($violations as $violation) {
            if (
                !is_array($violation)
                || !isset($violation['propertyPath'], $violation['message'])
                || !is_string($violation['propertyPath'])
                || !is_string($violation['message'])
            ) {
                continue;
            }

            $errors[] = [
                'propertyPath' => $violation['propertyPath'],
                'message' => $violation['message'],
            ];
        }

        if ([] === $errors) {
            throw new \UnexpectedValueException('La réponse de validation de l’API ne contient aucune violation exploitable.');
        }

        return $errors;
    }

    /**
     * Extracts the error message from an API Platform problem details response.
     *
     * @param array<string, mixed> $payload
     *
     * @throws \UnexpectedValueException
     */
    private function extractErrorDetail(array $payload): string
    {
        $detail = $payload['detail'] ?? $payload['hydra:description'] ?? null;

        if (!is_string($detail) || '' === trim($detail)) {
            throw new \UnexpectedValueException('La réponse d’erreur de l’API ne contient aucun message exploitable.');
        }

        return $detail;
    }
}
