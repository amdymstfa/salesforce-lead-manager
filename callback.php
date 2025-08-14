<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once 'PKCEHelper.php';

error_log("=== CALLBACK DEBUG ===");
error_log("Session ID: " . session_id());
error_log("URL complète: " . $_SERVER['REQUEST_URI']);
error_log("Paramètres GET: " . json_encode($_GET));
error_log("Code reçu: " . ($_GET['code'] ?? 'AUCUN'));
error_log("Error reçu: " . ($_GET['error'] ?? 'AUCUN'));
error_log("Error description: " . ($_GET['error_description'] ?? 'AUCUNE'));
error_log("Code verifier en session: " . (isset($_SESSION['code_verifier']) ? 'OUI' : 'NON'));

if (isset($_GET['error'])) {
    $error = $_GET['error'];
    $errorDescription = $_GET['error_description'] ?? 'Aucune description';
    error_log("❌ Erreur OAuth: $error - $errorDescription");
    die("❌ Erreur OAuth: $error<br>Description: $errorDescription<br><br><a href='index.php'>Retour</a>");
}

// Vérifier si on a reçu le code d'autorisation
if (isset($_GET['code'])) {
    $authCode = $_GET['code'];

    // Récupérer le code verifier de la session
    if (isset($_SESSION['code_verifier'])) {
        $codeVerifier = $_SESSION['code_verifier'];
        
        error_log("Code verifier utilisé: " . substr($codeVerifier, 0, 20) . "...");

        // Échanger le code contre un access token avec PKCE
        $tokenUrl = SalesforceConfig::LOGIN_URL . '/services/oauth2/token';
        $postData = [
            'grant_type' => 'authorization_code',
            'client_id' => SalesforceConfig::CLIENT_ID,
            'client_secret' => SalesforceConfig::CLIENT_SECRET,
            'redirect_uri' => SalesforceConfig::REDIRECT_URI,
            'code' => $authCode,
            'code_verifier' => $codeVerifier
        ];

        $debugData = $postData;
        $debugData['client_secret'] = '***HIDDEN***';
        error_log("Données envoyées: " . json_encode($debugData));

        // Faire la requête POST pour récupérer le token
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $tokenUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        error_log("Code HTTP: " . $httpCode);
        error_log("Réponse: " . $response);

        if ($httpCode !== 200) {
            die('❌ Erreur lors de l\'échange du token : ' . $response . '<br><br><a href="index.php">Retour</a>');
        }

        $tokenData = json_decode($response, true);

        if (!$tokenData || !isset($tokenData['access_token'])) {
            die('❌ Erreur : Token non reçu - ' . $response . '<br><br><a href="index.php">Retour</a>');
        }

        // Stocker le token et les infos en session
        $_SESSION['access_token'] = $tokenData['access_token'];
        $_SESSION['instance_url'] = $tokenData['instance_url'];
        $_SESSION['refresh_token'] = $tokenData['refresh_token'] ?? null;

        unset($_SESSION['code_verifier']);
        unset($_SESSION['code_challenge']);

        error_log("✅ Authentification réussie!");

        // Rediriger vers la page principale
        header('Location: index.php');
        exit();
    } else {
        error_log("❌ Code verifier manquant en session");
        die('❌ Erreur : Code verifier manquant en session<br><br><a href="index.php">Retour</a>');
    }
} else {
    error_log("❌ Code d'autorisation manquant");
    echo '<div style="padding: 20px; font-family: Arial;">';
    echo '<h2>❌ Erreur : Code d\'autorisation manquant</h2>';
    echo '<p><strong>Cela signifie que Salesforce n\'a pas redirigé correctement vers cette page.</strong></p>';
    echo '<h3>Vérifications à faire :</h3>';
    echo '<ol>';
    echo '<li><strong>URL de callback dans Salesforce :</strong> Doit être exactement <code>' . SalesforceConfig::REDIRECT_URI . '</code></li>';
    echo '<li><strong>Connected App :</strong> Vérifiez que PKCE est activé</li>';
    echo '<li><strong>CLIENT_ID :</strong> Doit correspondre à votre Connected App</li>';
    echo '<li><strong>Scopes :</strong> Doit inclure "full" et "refresh_token"</li>';
    echo '</ol>';
    echo '<p><a href="index.php" style="background: #007cba; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">Retour</a></p>';
    echo '</div>';
}
?>
