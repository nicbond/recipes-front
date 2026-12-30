<?php

namespace App\Controller\Consumer;

use App\Model\User\EmailChangeConfirmationResult;
use App\Security\User\ApiUser;
use App\Service\ConsumerEmailChangeConfirmationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class ConsumerEmailChangeConfirmationController extends AbstractController
{
    public function __construct(
        private readonly ConsumerEmailChangeConfirmationService $confirmationService,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    /**
     * isValidRequest only checks for the presence of parameters in the URL.
     */
    #[Route('/verification-adresse-email', name: 'app_consumer_email_change_confirmation', methods: ['GET'])]
    public function verify(Request $request): Response
    {
        $verificationData = $this->extractVerificationData($request->query->all());

        $response = $this->render(
            'consumer/account/email/change_confirmation.html.twig',
            [
                'verificationData' => $verificationData,
                'isValidRequest' => !\in_array('', $verificationData, true),
            ],
        );

        // The page carries the signed link: it must neither be cached nor leaked through the Referer header.
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    #[Route('/verification-adresse-email', name: 'app_consumer_email_change_confirmation_submit', methods: ['POST'])]
    public function confirm(Request $request): Response
    {
        $parameters = $request->request->all();
        $verificationData = $this->extractVerificationData($parameters);

        if (
            \in_array('', $verificationData, true)
            || !$this->isCsrfTokenValid(
                'confirm_email_change',
                $this->readString($parameters, '_csrf_token'),
            )
        ) {
            return $this->redirectToRoute('app_consumer_email_change_confirmation_invalid');
        }

        $result = $this->confirmationService->confirmEmailChange($verificationData);

        if (EmailChangeConfirmationResult::Confirmed === $result) {
            $this->closeAuthenticatedSession($request);
        }

        return $this->redirectToRoute(match ($result) {
            EmailChangeConfirmationResult::Confirmed => 'app_consumer_email_change_confirmation_completed',
            EmailChangeConfirmationResult::Invalid => 'app_consumer_email_change_confirmation_invalid',
            EmailChangeConfirmationResult::Failed => 'app_consumer_email_change_confirmation_error',
        });
    }

    #[Route('/verification-adresse-email/terminee', name: 'app_consumer_email_change_confirmation_completed', methods: ['GET'])]
    public function completed(): Response
    {
        return $this->render('consumer/account/email/change_confirmation_completed.html.twig');
    }

    #[Route('/verification-adresse-email/invalide', name: 'app_consumer_email_change_confirmation_invalid', methods: ['GET'])]
    public function invalid(): Response
    {
        return $this->render('consumer/account/email/change_confirmation_invalid.html.twig');
    }

    #[Route('/verification-adresse-email/erreur', name: 'app_consumer_email_change_confirmation_error', methods: ['GET'])]
    public function error(): Response
    {
        return $this->render('consumer/account/email/change_confirmation_error.html.twig');
    }

    /**
     * The JWT and the ApiUser of a logged-in consumer still carry the old email address,
     * which is the user identifier: the session is closed so that the user logs in again
     * with the new address.
     */
    private function closeAuthenticatedSession(Request $request): void
    {
        if (!$this->getUser() instanceof ApiUser) {
            return;
        }

        $this->tokenStorage->setToken(null);
        $request->getSession()->invalidate();

        // Added after invalidate(), otherwise the flash message would be wiped.
        $this->addFlash('info', 'Votre adresse e-mail a été modifiée. Veuillez vous reconnecter avec votre nouvelle adresse.');
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array{id: string, emailChangeToken: string, expires: string, signature: string, token: string}
     */
    private function extractVerificationData(array $parameters): array
    {
        return [
            'id' => $this->readString($parameters, 'id'),
            'emailChangeToken' => $this->readString($parameters, 'emailChangeToken'),
            'expires' => $this->readString($parameters, 'expires'),
            'signature' => $this->readString($parameters, 'signature'),
            'token' => $this->readString($parameters, 'token'),
        ];
    }

    /**
     * A missing or non-scalar value (for example "?id[]=x") becomes an empty string,
     * which makes the link invalid instead of raising an exception.
     *
     * @param array<string, mixed> $parameters
     */
    private function readString(array $parameters, string $name): string
    {
        $value = $parameters[$name] ?? null;

        return \is_string($value) ? $value : '';
    }
}
