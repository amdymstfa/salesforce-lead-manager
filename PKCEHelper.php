<?php
class PKCEHelper {
    /**
     * Génère un code verifier aléatoire pour PKCE
     * RFC 7636: 43-128 caractères, recommandé 43
     */
    public static function generateCodeVerifier($length = 43) {
        $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._';
        $codeVerifier = '';
        
        for ($i = 0; $i < $length; $i++) {
            $codeVerifier .= $characters[random_int(0, strlen($characters) - 1)];
        }
        
        return $codeVerifier;
    }
    
    /**
     * Génère le code challenge à partir du code verifier
     */
    public static function generateCodeChallenge($codeVerifier) {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }
}
?>
