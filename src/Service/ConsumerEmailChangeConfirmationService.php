<?php

namespace App\Service;

use App\Model\User\EmailChangeConfirmationResult;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

final readonly class ConsumerEmailChangeConfirmationService
{
    private const EMAIL_CHANGE_CONFIRMATION_PATH = '/users/confirm-email-change';

    /** Statuses meaning "this link cannot be used": the consumer must request a new change. */
    private const INVALID_LINK_STATUSES = [
        Response::HTTP_BAD_REQUEST,
        Response::HTTP_NOT_FOUND,
        Response::HTTP_GONE,
        Response::HTTP_UNPROCESSABLE_ENTITY,
    ];

    public function __construct(
        private ApiService $apiService,
        private LoggerInterface $logger,
        #[Autowire('%env(resolve:API_BACK_PUBLIC_HOST)%')]
        private string $apiBackPublicHost,
    ) {
    }

    /**
     * Forwards the signed confirmation parameters to the API.
     *
     * @param array{
     *     id: string,
     *     emailChangeToken: string,
     *     expires: string,
     *     signature: string,
     *     token: string
     * } $parameters
     */
    public function confirmEmailChange(array $parameters): EmailChangeConfirmationResult
    {
        try {
            $statusCode = $this->apiService->request(
                'POST',
                self::EMAIL_CHANGE_CONFIRMATION_PATH,
                [
                    'headers' => [
                        'Host' => $this->apiBackPublicHost,
                    ],
                    'query' => $parameters,
                ],
            )->getStatusCode();
        } catch (TransportExceptionInterface $exception) {
            $this->logger->error('Email change confirmation: the API could not be reached.', ['exception_class' => $exception::class]);

            return EmailChangeConfirmationResult::Failed;
        }

        if (Response::HTTP_NO_CONTENT === $statusCode) {
            return EmailChangeConfirmationResult::Confirmed;
        }

        if (\in_array($statusCode, self::INVALID_LINK_STATUSES, true)) {
            return EmailChangeConfirmationResult::Invalid;
        }

        $this->logger->error('Email change confirmation: unexpected response from the API.', ['status_code' => $statusCode]);

        return EmailChangeConfirmationResult::Failed;
    }
}
