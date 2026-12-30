<?php

namespace App\Model\User;

use Symfony\Component\Validator\Constraints as Assert;

class EmailChange
{
    public function __construct(
        #[Assert\NotBlank(message: 'form.email.required')]
        #[Assert\Email(message: 'form.email.invalid')]
        private ?string $newEmail = null,
        #[Assert\NotBlank(message: 'form.password.required')]
        private ?string $currentPassword = null,
    ) {
    }

    public function getNewEmail(): ?string
    {
        return $this->newEmail;
    }

    public function setNewEmail(?string $newEmail): self
    {
        $this->newEmail = $newEmail;

        return $this;
    }

    public function getCurrentPassword(): ?string
    {
        return $this->currentPassword;
    }

    public function setCurrentPassword(?string $currentPassword): self
    {
        $this->currentPassword = $currentPassword;

        return $this;
    }
}
