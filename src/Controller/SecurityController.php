<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_home');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $entityManager,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_home');
        }

        $errors = [];
        $formData = [
            'fullName' => '',
            'email' => '',
            'phone' => '',
            'city' => 'Agadir',
            'bio' => '',
        ];

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('register', (string) $request->request->get('_csrf_token'))) {
                $errors[] = 'Jeton de sécurité invalide. Veuillez réessayer.';
            } else {
                $formData['fullName'] = trim((string) $request->request->get('full_name', ''));
                $formData['email'] = mb_strtolower(trim((string) $request->request->get('email', '')));
                $formData['phone'] = trim((string) $request->request->get('phone', ''));
                $formData['city'] = trim((string) $request->request->get('city', ''));
                $formData['bio'] = trim((string) $request->request->get('bio', ''));
                $plainPassword = (string) $request->request->get('password', '');

                if (mb_strlen($formData['fullName']) < 2) {
                    $errors[] = 'Le nom complet doit contenir au moins 2 caractères.';
                }
                if (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'Adresse email invalide.';
                } elseif ($userRepository->findOneBy(['email' => $formData['email']]) !== null) {
                    $errors[] = 'Un compte existe déjà avec cette adresse email.';
                }
                if (mb_strlen($plainPassword) < 6) {
                    $errors[] = 'Le mot de passe doit contenir au moins 6 caractères.';
                }

                if ($errors === []) {
                    $user = (new User())
                        ->setFullName($formData['fullName'])
                        ->setEmail($formData['email'])
                        ->setPhone($formData['phone'] !== '' ? $formData['phone'] : null)
                        ->setCity($formData['city'] !== '' ? $formData['city'] : null)
                        ->setBio($formData['bio'] !== '' ? $formData['bio'] : null)
                        ->setRoles(['ROLE_USER']);
                    $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

                    $entityManager->persist($user);
                    $entityManager->flush();

                    $this->addFlash('success', 'Compte créé avec succès ! Vous pouvez maintenant vous connecter.');

                    return $this->redirectToRoute('app_login');
                }
            }
        }

        return $this->render('security/register.html.twig', [
            'errors' => $errors,
            'formData' => $formData,
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('Intercepted by Symfony logout firewall.');
    }
}
