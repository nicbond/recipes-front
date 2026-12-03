<?php

namespace App\Service;

use App\Exception\ApiUnauthorizedException;
use App\Model\User\Address;
use App\Model\User\Identity;
use App\Security\User\ApiUser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final readonly class ConsumerProfileService
{
    private const PROFILE_PATH = '/me/profile';

    public function __construct(private ApiService $apiService)
    {
    }

    /**
     * Retrieves the identity and address of the logged-in consumer.
     *
     * @return array{identity: Identity, address: Address}
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     * @throws \UnexpectedValueException
     */
    public function getProfileData(ApiUser $apiUser): array
    {
        $payload = $this->fetchProfilePayload($apiUser);

        return [
            'identity' => $this->createIdentityFromResponse($payload),
            'address' => $this->createAddressFromResponse($payload),
        ];
    }

    /**
     * Updates the identity of the logged-in consumer.
     *
     * @return list<array{propertyPath: string, message: string}>
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     * @throws \UnexpectedValueException
     */
    public function updateIdentity(ApiUser $apiUser, Identity $identity): array
    {
        return $this->patchProfile($apiUser, [
            'identity' => [
                'gender' => $identity->getGender(),
                'firstname' => $identity->getFirstname(),
                'lastname' => $identity->getLastname(),
                'birthdate' => $identity->getBirthdate()?->format('Y-m-d'),
            ],
        ]);
    }

    /**
     * Updates the address of the logged-in consumer.
     *
     * @return list<array{propertyPath: string, message: string}>
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     * @throws \UnexpectedValueException
     */
    public function updateAddress(ApiUser $apiUser, Address $address): array
    {
        return $this->patchProfile($apiUser, [
            'address' => [
                'street' => $address->getStreet(),
                'complement' => $address->getComplement(),
                'postalCode' => $address->getPostalCode(),
                'city' => $address->getCity(),
                'countryCode' => $address->getCountryCode(),
                'phoneNumber' => $address->getPhoneNumber(),
                'extraInformation' => $address->getExtraInformation(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     */
    private function fetchProfilePayload(ApiUser $apiUser): array
    {
        $response = $this->apiService->request(
            'GET',
            self::PROFILE_PATH,
            token: $apiUser->getToken(),
        );

        /** @var array<string, mixed> $payload */
        $payload = $response->toArray();

        return $payload;
    }

    /**
     * Sends a partial update of the profile.
     *
     * @param array<string, mixed> $body
     *
     * @return list<array{propertyPath: string, message: string}> validation errors, empty on success
     *
     * @throws ApiUnauthorizedException
     * @throws ExceptionInterface
     * @throws \UnexpectedValueException
     */
    private function patchProfile(ApiUser $apiUser, array $body): array
    {
        $response = $this->apiService->request(
            'PATCH',
            self::PROFILE_PATH,
            [
                'headers' => [
                    'Content-Type' => 'application/merge-patch+json',
                ],
                'json' => $body,
            ],
            $apiUser->getToken(),
        );

        if (Response::HTTP_UNPROCESSABLE_ENTITY === $response->getStatusCode()) {
            /** @var array<string, mixed> $payload */
            $payload = $response->toArray(false);

            return $this->extractValidationErrors($payload);
        }

        // Throws on any other 4xx/5xx status.
        $response->getContent();

        return [];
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
     * Constructs an identity based on the API response.
     *
     * @param array<string, mixed> $payload
     *
     * @throws \UnexpectedValueException
     */
    private function createIdentityFromResponse(array $payload): Identity
    {
        $identity = $payload['identity'] ?? null;

        if (!is_array($identity)) {
            throw new \UnexpectedValueException('La réponse de l’API ne contient pas d’identité valide.');
        }

        $birthdate = null;

        if (isset($identity['birthdate']) && is_string($identity['birthdate'])) {
            $birthdate = \DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $identity['birthdate'],
            );

            if (
                false === $birthdate
                || $birthdate->format('Y-m-d') !== $identity['birthdate']
            ) {
                throw new \UnexpectedValueException('L’API a retourné une date de naissance invalide.');
            }
        }

        return new Identity(
            gender: isset($identity['gender']) && is_string($identity['gender'])
                ? $identity['gender']
                : null,
            firstname: isset($identity['firstname']) && is_string($identity['firstname'])
                ? $identity['firstname']
                : null,
            lastname: isset($identity['lastname']) && is_string($identity['lastname'])
                ? $identity['lastname']
                : null,
            birthdate: $birthdate,
        );
    }

    /**
     * Constructs an address based on the API response.
     *
     * @param array<string, mixed> $payload
     *
     * @throws \UnexpectedValueException
     */
    private function createAddressFromResponse(array $payload): Address
    {
        $address = $payload['address'] ?? null;

        if (!is_array($address)) {
            throw new \UnexpectedValueException('La réponse de l’API ne contient pas d’adresse valide.');
        }

        $addressData = [];

        foreach ($address as $key => $value) {
            if (is_string($key)) {
                $addressData[$key] = $value;
            }
        }

        return new Address(
            street: $this->getNullableString($addressData, 'street'),
            complement: $this->getNullableString($addressData, 'complement'),
            postalCode: $this->getNullableString($addressData, 'postalCode'),
            city: $this->getNullableString($addressData, 'city'),
            countryCode: $this->getNullableString($addressData, 'countryCode') ?? 'FR',
            phoneNumber: $this->getNullableString($addressData, 'phoneNumber'),
            extraInformation: $this->getNullableString($addressData, 'extraInformation'),
        );
    }

    /**
     * Retrieves a nullable string from API data.
     *
     * @param array<string, mixed> $data
     *
     * @throws \UnexpectedValueException
     */
    private function getNullableString(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (null !== $value && !is_string($value)) {
            throw new \UnexpectedValueException(sprintf('L’API a retourné une valeur invalide pour "%s".', $key));
        }

        return $value;
    }
}
