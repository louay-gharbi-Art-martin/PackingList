<?php
// src/Controllers/AuthController.php

namespace App\Controllers;

use App\Lib\Auth;
use App\Lib\Request;
use App\Lib\Response;

class AuthController extends BaseController
{
    /**
     * Affiche le formulaire de connexion.
     * Si l'utilisateur est déjà connecté, le redirige vers la page d'accueil.
     *
     * @param Request $request
     * @return Response
     */
    public function showLoginForm(Request $request): Response
    {
    if (Auth::isLoggedIn()) {
        return $this->redirect('/');
    }

    $data = [
        'pageTitle' => 'Connexion - ' . APP_NAME,
        'request' => $request // << AJOUTER L'OBJET REQUEST ICI
    ];
    
    return $this->view('auth/login.php', $data);
    }

    /**
     * Traite la soumission du formulaire de connexion.
     *
     * @param Request $request
     * @return Response
     */
    public function login(Request $request): Response
    {
        if (Auth::isLoggedIn()) {
            return $this->redirect('/');
        }

        $username = $request->post('username');
        $password = $request->post('password');
        // $rememberMe = $request->post('remember_me') === 'on'; // Si vous implémentez "Se souvenir de moi"

        if (empty($username) || empty($password)) {
            $this->flash(FLASH_ERROR, 'Veuillez saisir votre nom d\'utilisateur et votre mot de passe.');
            // $request->sessionSet('login_error', 'Veuillez saisir votre nom d\'utilisateur et votre mot de passe.');
            return $this->redirect('/login');
        }

        if (Auth::login($username, $password)) {
            // Connexion réussie
            $this->flash(FLASH_SUCCESS, 'Connexion réussie. Bienvenue ' . htmlspecialchars($username) . '!');
            
            // Rediriger vers la page d'accueil ou une page protégée
            // Vous pourriez avoir une URL de redirection stockée en session
            // $redirectTo = $request->sessionGet('redirect_after_login', '/');
            // $request->sessionRemove('redirect_after_login');
            // return $this->redirect($redirectTo);
            return $this->redirect('/'); // Pour l'instant, redirection simple
        } else {
            // Échec de la connexion
            $this->flash(FLASH_ERROR, 'Nom d\'utilisateur ou mot de passe incorrect, ou compte inactif.');
            // $request->sessionSet('login_error', 'Nom d\'utilisateur ou mot de passe incorrect.');
            return $this->redirect('/login');
        }
    }

    /**
     * Déconnecte l'utilisateur.
     *
     * @param Request $request
     * @return Response
     */
    public function logout(Request $request): Response
    {
        Auth::logout();
        $this->flash(FLASH_INFO, 'Vous avez été déconnecté.');
        return $this->redirect('/login'); // Rediriger vers la page de connexion après la déconnexion
    }
}