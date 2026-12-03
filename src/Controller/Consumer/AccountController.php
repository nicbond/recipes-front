<?php

namespace App\Controller\Consumer;

use App\Form\Consumer\AddressType;
use App\Form\Consumer\IdentityType;
use App\Model\User\Address;
use App\Model\User\Identity;
use App\Security\User\ApiUser;
use App\Service\ConsumerProfileService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class AccountController extends AbstractController
{
    /**
     * Settings of the identity form: API violation path => form field, and messages.
     */
    private const IDENTITY_FORM = [
        'fields' => [
            'identity.gender' => 'gender',
            'identity.firstName' => 'firstname',
            'identity.lastName' => 'lastname',
            'identity.birthdate' => 'birthdate',
        ],
        'success' => 'Vos informations personnelles ont bien été mises à jour.',
        'error' => 'Une erreur est survenue lors de la mise à jour de vos informations personnelles. Veuillez réessayer.',
        'log' => 'Erreur lors de la mise à jour de l’identité du consommateur.',
    ];

    /**
     * Settings of the address form.
     */
    private const ADDRESS_FORM = [
        'fields' => [
            'address.street' => 'street',
            'address.complement' => 'complement',
            'address.postalCode' => 'postalCode',
            'address.city' => 'city',
            'address.countryCode' => 'countryCode',
            'address.phoneNumber' => 'phoneNumber',
            'address.extraInformation' => 'extraInformation',
        ],
        'success' => 'Votre adresse a bien été mise à jour.',
        'error' => 'Une erreur est survenue lors de la mise à jour de votre adresse. Veuillez réessayer.',
        'log' => 'Erreur lors de la mise à jour de l’adresse du consommateur.',
    ];

    #[Route('/mon-compte', name: 'app_account', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        ConsumerProfileService $consumerProfileService,
        LoggerInterface $logger,
    ): Response {
        $apiUser = $this->getUser();

        if (!$apiUser instanceof ApiUser) {
            throw $this->createAccessDeniedException();
        }

        try {
            $profileData = $consumerProfileService->getProfileData($apiUser);
        } catch (ExceptionInterface|\UnexpectedValueException $exception) {
            $logger->error(
                'Erreur lors du chargement du profil du consommateur.',
                ['exception' => $exception],
            );

            $this->addFlash('danger', 'Une erreur est survenue lors du chargement de votre compte. Veuillez réessayer.');

            return $this->redirectToRoute('app_home');
        }

        $identity = $profileData['identity'];
        $address = $profileData['address'];

        $edit = $request->query->get('edit');
        $editIdentity = 'identity' === $edit;
        $editAddress = 'address' === $edit;

        // Each form works on a copy of the data confirmed by the API.
        $identityForm = $this->createForm(IdentityType::class, clone $identity);
        $addressForm = $this->createForm(AddressType::class, clone $address);

        $activeForm = null;

        if ($editIdentity) {
            $activeForm = $identityForm;

            $updated = $this->processProfileForm(
                $identityForm,
                $request,
                Identity::class,
                static fn (Identity $submitted) => $consumerProfileService->updateIdentity($apiUser, $submitted),
                self::IDENTITY_FORM,
                $logger,
            );

            if ($updated) {
                return $this->redirectToRoute('app_account');
            }
        }

        if ($editAddress) {
            $activeForm = $addressForm;

            $updated = $this->processProfileForm(
                $addressForm,
                $request,
                Address::class,
                static fn (Address $submitted) => $consumerProfileService->updateAddress($apiUser, $submitted),
                self::ADDRESS_FORM,
                $logger,
            );

            if ($updated) {
                return $this->redirectToRoute('app_account');
            }
        }

        $statusCode = null !== $activeForm && $activeForm->isSubmitted() && !$activeForm->isValid()
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('consumer/account/index.html.twig', [
            'identity' => $identity,
            'address' => $address,
            'editIdentity' => $editIdentity,
            'editAddress' => $editAddress,
            'identityForm' => $identityForm->createView(),
            'addressForm' => $addressForm->createView(),
        ], new Response(status: $statusCode));
    }

    /**
     * Handles the submission of one profile form and sends it to the API.
     *
     * @template T of object
     *
     * @param FormInterface<mixed>                                                              $form
     * @param class-string<T>                                                                   $dataClass
     * @param \Closure(T): list<array{propertyPath: string, message: string}>                   $update
     * @param array{fields: array<string, string>, success: string, error: string, log: string} $settings
     *
     * @return bool true when the API accepted the update
     */
    private function processProfileForm(
        FormInterface $form,
        Request $request,
        string $dataClass,
        \Closure $update,
        array $settings,
        LoggerInterface $logger,
    ): bool {
        $form->handleRequest($request);

        if (!$form->isSubmitted() || !$form->isValid()) {
            return false;
        }

        $submitted = $form->getData();

        if (!$submitted instanceof $dataClass) {
            throw new \LogicException(sprintf('Le formulaire doit retourner une instance de %s.', $dataClass));
        }

        try {
            $violations = $update($submitted);
        } catch (ExceptionInterface|\UnexpectedValueException $exception) {
            $logger->error($settings['log'], ['exception' => $exception]);
            $this->addFlash('danger', $settings['error']);

            return false;
        }

        if ([] === $violations) {
            $this->addFlash('success', $settings['success']);

            return true;
        }

        $this->addViolationsToForm($form, $violations, $settings['fields']);

        return false;
    }

    /**
     * @param FormInterface<mixed>                               $form
     * @param list<array{propertyPath: string, message: string}> $violations
     * @param array<string, string>                              $fieldMap
     */
    private function addViolationsToForm(
        FormInterface $form,
        array $violations,
        array $fieldMap,
    ): void {
        foreach ($violations as $violation) {
            $field = $fieldMap[$violation['propertyPath']] ?? null;
            $target = null !== $field && $form->has($field)
                ? $form->get($field)
                : $form;

            $target->addError(new FormError($violation['message']));
        }
    }
}
