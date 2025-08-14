<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config.php';
require_once 'PKCEHelper.php';

$authUrl = null;

// Si l'utilisateur n'est pas encore connecté
if (!isset($_SESSION['access_token'])) {
    if (!isset($_SESSION['code_verifier'])) {
        // Générer un nouveau code_verifier et code_challenge
        $codeVerifier = PKCEHelper::generateCodeVerifier();
        $codeChallenge = PKCEHelper::generateCodeChallenge($codeVerifier);
        $_SESSION['code_verifier'] = $codeVerifier;
        $_SESSION['code_challenge'] = $codeChallenge;
    } else {
        // Utiliser le code_verifier existant et régénérer le code_challenge si nécessaire
        $codeVerifier = $_SESSION['code_verifier'];
        if (!isset($_SESSION['code_challenge'])) {
            $codeChallenge = PKCEHelper::generateCodeChallenge($codeVerifier);
            $_SESSION['code_challenge'] = $codeChallenge;
        } else {
            $codeChallenge = $_SESSION['code_challenge'];
        }
    }

    $authUrl = SalesforceConfig::LOGIN_URL . '/services/oauth2/authorize?' . http_build_query([
        'response_type' => 'code',
        'client_id' => SalesforceConfig::CLIENT_ID,
        'redirect_uri' => SalesforceConfig::REDIRECT_URI,
        'scope' => 'full refresh_token',
        'code_challenge' => $codeChallenge,
        'code_challenge_method' => 'S256'
    ]);
    
    // Debug: Log the authorization URL
    error_log("=== OAUTH DEBUG ===");
    error_log("Code Verifier: " . substr($codeVerifier, 0, 20) . "...");
    error_log("Code Challenge: " . substr($codeChallenge, 0, 20) . "...");
    error_log("Auth URL: " . $authUrl);
}

// Forcer le reset de la session OAuth si demandé
if (isset($_GET['reset_oauth'])) {
    unset($_SESSION['code_verifier']);
    unset($_SESSION['code_challenge']);
    unset($_SESSION['access_token']);
    unset($_SESSION['refresh_token']);
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salesforce Lead Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen">

<?php if (!isset($_SESSION['access_token'])): ?>
    <!-- Page d'authentification OAuth -->
    <div class="min-h-screen flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-md w-full space-y-8">
            <div class="bg-white p-8 rounded-lg shadow-lg">
                <div class="text-center">
                    <h2 class="text-3xl font-bold text-gray-900 mb-2">🔐 Salesforce OAuth</h2>
                    <p class="text-gray-600 mb-6">Connectez-vous à Salesforce pour gérer les Leads</p>
                </div>
                
                <div class="space-y-4">
                    <a href="<?= htmlspecialchars($authUrl) ?>" 
                       class="w-full flex justify-center py-3 px-4 border border-transparent rounded-md shadow-sm text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 transition duration-200">
                        🚀 Se connecter à Salesforce
                    </a>
                    
                    <!-- Added debugging information and detailed setup instructions -->
                    <div class="bg-blue-100 border border-blue-400 text-blue-700 px-4 py-3 rounded text-sm">
                        <p><strong>🔍 Debug Info:</strong></p>
                        <p><strong>URL de callback:</strong> <code><?= SalesforceConfig::REDIRECT_URI ?></code></p>
                        <p><strong>Client ID:</strong> <code><?= substr(SalesforceConfig::CLIENT_ID, 0, 20) ?>...</code></p>
                    </div>
                    
                    <div class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded text-sm">
                        <p><strong>⚠️ Configuration Salesforce Required:</strong></p>
                        <ol class="list-decimal list-inside mt-2 space-y-1">
                            <li><strong>Créer une Connected App:</strong>
                                <ul class="list-disc list-inside ml-4 mt-1">
                                    <li>Setup → App Manager → New Connected App</li>
                                    <li>Nom: "Lead Manager App"</li>
                                    <li>Contact Email: votre email</li>
                                </ul>
                            </li>
                            <li><strong>OAuth Settings:</strong>
                                <ul class="list-disc list-inside ml-4 mt-1">
                                    <li>✅ Enable OAuth Settings</li>
                                    <li><strong>Callback URL:</strong> <code><?= SalesforceConfig::REDIRECT_URI ?></code></li>
                                    <li><strong>Scopes:</strong> Full access (full), Refresh token (refresh_token)</li>
                                    <li>✅ Require Secret for Web Server Flow</li>
                                    <li>✅ Enable PKCE</li>
                                </ul>
                            </li>
                            <li><strong>Après création:</strong>
                                <ul class="list-disc list-inside ml-4 mt-1">
                                    <li>Copier Consumer Key → CLIENT_ID dans config.php</li>
                                    <li>Copier Consumer Secret → CLIENT_SECRET dans config.php</li>
                                </ul>
                            </li>
                        </ol>
                    </div>

                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded text-sm">
                        <p><strong>❌ Si vous obtenez "Code d'autorisation manquant":</strong></p>
                        <ul class="list-disc list-inside mt-2 space-y-1">
                            <li>Vérifiez que l'URL de callback est exactement: <code><?= SalesforceConfig::REDIRECT_URI ?></code></li>
                            <li>Vérifiez que PKCE est activé dans la Connected App</li>
                            <li>Vérifiez que le CLIENT_ID correspond à votre Connected App</li>
                            <li>Essayez de recréer la Connected App si nécessaire</li>
                        </ul>
                    </div>

                    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded text-sm">
                        <p><strong>❌ Si vous obtenez "invalid code verifier":</strong></p>
                        <ul class="list-disc list-inside mt-2 space-y-1">
                            <li>Vérifiez que l'URL de callback est exactement: <code><?= SalesforceConfig::REDIRECT_URI ?></code></li>
                            <li>Vérifiez que PKCE est activé dans la Connected App</li>
                            <li>Vérifiez que le CLIENT_ID correspond à votre Connected App</li>
                            <li><strong>🔄 <a href="?reset_oauth=1" class="underline text-red-800 hover:text-red-900">Cliquez ici pour forcer un reset OAuth</a></strong></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php else: ?>
<!-- Interface principale avec onglets -->
    <div class="max-w-4xl mx-auto py-8 px-4">
        <div class="bg-white shadow-lg rounded-lg">
            <!-- Header -->
            <div class="px-8 pt-6 pb-4">
                <div class="flex justify-between items-center">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900 mb-2">Salesforce Lead Management</h1>
                        <p class="text-sm text-red-600">* = Required Information</p>
                    </div>
                    <a href="logout.php" class="inline-flex items-center px-3 py-2 border border-red-300 text-red-600 hover:text-red-800 hover:bg-red-50 text-sm rounded-md transition duration-200">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        Déconnexion
                    </a>
                </div>
            </div>

            <!-- Ajout des onglets pour CV et formulaire manuel -->
            <!-- Onglets -->
            <div class="border-b border-gray-200">
                <nav class="flex space-x-8 px-8" aria-label="Tabs">
                    <button id="cvTab" class="tab-button active py-2 px-1 border-b-2 border-blue-500 font-medium text-sm text-blue-600">
                        📄 Upload CV
                    </button>
                    <button id="formTab" class="tab-button py-2 px-1 border-b-2 border-transparent font-medium text-sm text-gray-500 hover:text-gray-700 hover:border-gray-300">
                        ✏️ Formulaire Manuel
                    </button>
                </nav>
            </div>

            <!-- Messages d'alerte -->
            <div id="messageContainer" class="mx-8 mt-6"></div>

            <!-- Section Upload CV -->
            <div id="cvSection" class="tab-content p-8">
                <div class="max-w-2xl mx-auto">
                    <h2 class="text-xl font-semibold text-gray-900 mb-4">Upload CV pour création automatique de Lead</h2>
                    
                    <!-- Zone de drop -->
                    <div id="dropZone" class="border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-blue-400 transition-colors cursor-pointer">
                        <div class="space-y-4">
                            <div class="mx-auto w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center">
                                <svg class="w-8 h-8 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"></path>
                                </svg>
                            </div>
                            <div>
                                <p class="text-lg font-medium text-gray-900">Glissez votre CV ici</p>
                                <p class="text-sm text-gray-500">ou cliquez pour sélectionner</p>
                                <p class="text-xs text-gray-400 mt-2">Formats supportés: PDF, DOC, DOCX (max 10MB)</p>
                            </div>
                        </div>
                        <input type="file" id="cvFileInput" class="hidden" accept=".pdf,.doc,.docx" />
                    </div>

                    <!-- Fichier sélectionné -->
                    <div id="selectedFile" class="hidden mt-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-blue-100 rounded-lg flex items-center justify-center">
                                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <p id="fileName" class="font-medium text-gray-900"></p>
                                    <p id="fileSize" class="text-sm text-gray-500"></p>
                                </div>
                            </div>
                            <button id="removeFile" class="text-red-500 hover:text-red-700">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Bouton de traitement -->
                    <div class="mt-6">
                        <button id="processCvBtn" class="w-full bg-blue-600 text-white py-3 px-4 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition duration-200" disabled>
                            <span id="processBtnText">Analyser le CV et créer le Lead</span>
                            <div id="processBtnSpinner" class="hidden inline-block ml-2 w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                        </button>
                    </div>

                    <!-- Résultats du parsing -->
                    <div id="cvResults" class="hidden mt-6 p-4 bg-green-50 border border-green-200 rounded-lg">
                        <h3 class="font-semibold text-green-800 mb-2">Informations extraites du CV :</h3>
                        <div id="extractedData" class="text-sm text-green-700"></div>
                    </div>
                </div>
            </div>

            <!-- Section Formulaire Manuel (existant) -->
            <div id="formSection" class="tab-content hidden p-8">
                <form id="leadForm" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                        <!-- Left Column - Name Section -->
                        <div class="space-y-4">
                            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Name</h3>
                            
                            <!-- Salutation -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Salutation</label>
                                <select name="Salutation" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    <option value="">--None--</option>
                                    <option value="Mr.">Mr.</option>
                                    <option value="Ms.">Ms.</option>
                                    <option value="Mrs.">Mrs.</option>
                                    <option value="Dr.">Dr.</option>
                                    <option value="Prof.">Prof.</option>
                                </select>
                            </div>

                            <!-- First Name -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
                                <input type="text" name="FirstName" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="First Name">
                            </div>

                            <!-- Last Name (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    <span class="text-red-600">*</span> Last Name
                                </label>
                                <input type="text" name="LastName" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="Last Name">
                            </div>

                            <!-- Company (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    <span class="text-red-600">*</span> Company
                                </label>
                                <input type="text" name="Company" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="Company">
                            </div>

                            <!-- Email -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                                <input type="email" name="Email" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="email@example.com">
                            </div>

                            <!-- Lead Status (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    <span class="text-red-600">*</span> Lead Status
                                </label>
                                <select name="Status" required 
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    <option value="Open - Not Contacted">Open - Not Contacted</option>
                                    <option value="Working - Contacted">Working - Contacted</option>
                                    <option value="Closed - Converted">Closed - Converted</option>
                                    <option value="Closed - Not Converted">Closed - Not Converted</option>
                                </select>
                            </div>
                        </div>

                        <!-- Right Column - Address Section -->
                        <div class="space-y-4">
                            <h3 class="text-lg font-semibold text-gray-800 border-b pb-2">Address</h3>
                            
                            <!-- Country -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Country</label>
                                <select name="Country" 
                                        class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    <option value="">--None--</option>
                                    <option value="Senegal">Senegal</option>
                                    <option value="France">France</option>
                                    <option value="Morocco">Morocco</option>
                                    <option value="Algeria">Algeria</option>
                                    <option value="Tunisia">Tunisia</option>
                                    <option value="Ivory Coast">Ivory Coast</option>
                                    <option value="Mali">Mali</option>
                                    <option value="Burkina Faso">Burkina Faso</option>
                                </select>
                            </div>

                            <!-- Street -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Street</label>
                                <textarea name="Street" rows="3" 
                                          class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                          placeholder="Street address"></textarea>
                            </div>

                            <!-- City and State/Province -->
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">City</label>
                                    <input type="text" name="City" 
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                           placeholder="City">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">State/Province</label>
                                    <select name="State" 
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="">--None--</option>
                                        <option value="Dakar">Dakar</option>
                                        <option value="Thiès">Thiès</option>
                                        <option value="Saint-Louis">Saint-Louis</option>
                                        <option value="Kaolack">Kaolack</option>
                                        <option value="Ziguinchor">Ziguinchor</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Zip/Postal Code -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Zip/Postal Code</label>
                                <input type="text" name="PostalCode" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="Postal Code">
                            </div>

                            <!-- Phone -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Phone</label>
                                <input type="tel" name="Phone" id="phone" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="(123)4567-890" maxlength="13">
                            </div>

                            <!-- LinkedIn Profile (Required) -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">
                                    <span class="text-red-600">*</span> LinkedIn Profile
                                </label>
                                <input type="url" name="LinkedIn_Profile__c" required 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="https://linkedin.com/in/your-profile">
                            </div>

                            <!-- Website -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Website</label>
                                <input type="url" name="Website" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500" 
                                       placeholder="https://www.example.com">
                            </div>
                        </div>
                    </div>

                    <!-- Submit Buttons -->
                    <div class="flex justify-end space-x-4 pt-6 border-t">
                        <button type="button" id="cancelBtn" 
                                class="px-6 py-2 border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-500 transition duration-200">
                            Cancel
                        </button>
                        <button type="submit" id="saveBtn" 
                                class="px-6 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:opacity-50 disabled:cursor-not-allowed transition duration-200">
                            Save
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

<?php endif; ?>

    <!-- JavaScript pour la gestion des onglets et du CV -->
    <script>
        // Gestion des onglets
        document.getElementById('cvTab').addEventListener('click', function() {
            showTab('cv');
        });
        
        document.getElementById('formTab').addEventListener('click', function() {
            showTab('form');
        });
        
        function showTab(tab) {
            // Masquer tous les contenus
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
            });
            
            // Désactiver tous les onglets
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active', 'border-blue-500', 'text-blue-600');
                button.classList.add('border-transparent', 'text-gray-500');
            });
            
            // Activer l'onglet sélectionné
            if (tab === 'cv') {
                document.getElementById('cvSection').classList.remove('hidden');
                document.getElementById('cvTab').classList.add('active', 'border-blue-500', 'text-blue-600');
                document.getElementById('cvTab').classList.remove('border-transparent', 'text-gray-500');
            } else {
                document.getElementById('formSection').classList.remove('hidden');
                document.getElementById('formTab').classList.add('active', 'border-blue-500', 'text-blue-600');
                document.getElementById('formTab').classList.remove('border-transparent', 'text-gray-500');
            }
        }

        // Gestion de l'upload de CV
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('cvFileInput');
        const selectedFile = document.getElementById('selectedFile');
        const processCvBtn = document.getElementById('processCvBtn');
        let currentFile = null;

        // Événements drag & drop
        dropZone.addEventListener('click', () => fileInput.click());
        dropZone.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropZone.classList.add('border-blue-400', 'bg-blue-50');
        });
        dropZone.addEventListener('dragleave', () => {
            dropZone.classList.remove('border-blue-400', 'bg-blue-50');
        });
        dropZone.addEventListener('drop', (e) => {
            e.preventDefault();
            dropZone.classList.remove('border-blue-400', 'bg-blue-50');
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                handleFileSelection(files[0]);
            }
        });

        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                handleFileSelection(e.target.files[0]);
            }
        });

        function handleFileSelection(file) {
            // Vérifier le type de fichier
            const allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
            if (!allowedTypes.includes(file.type)) {
                showMessage('Erreur : Format de fichier non supporté. Utilisez PDF, DOC ou DOCX.', 'error');
                return;
            }

            // Vérifier la taille (10MB max)
            if (file.size > 10 * 1024 * 1024) {
                showMessage('Erreur : Le fichier est trop volumineux (max 10MB).', 'error');
                return;
            }

            currentFile = file;
            
            // Afficher les informations du fichier
            document.getElementById('fileName').textContent = file.name;
            document.getElementById('fileSize').textContent = formatFileSize(file.size);
            selectedFile.classList.remove('hidden');
            processCvBtn.disabled = false;
        }

        document.getElementById('removeFile').addEventListener('click', () => {
            currentFile = null;
            selectedFile.classList.add('hidden');
            processCvBtn.disabled = true;
            fileInput.value = '';
        });

        // Traitement du CV
        processCvBtn.addEventListener('click', async () => {
            if (!currentFile) return;

            const btnText = document.getElementById('processBtnText');
            const btnSpinner = document.getElementById('processBtnSpinner');
            
            // Afficher le spinner
            btnText.textContent = 'Analyse en cours...';
            btnSpinner.classList.remove('hidden');
            processCvBtn.disabled = true;

            const formData = new FormData();
            formData.append('cv_file', currentFile);

            try {
                const response = await fetch('process_cv.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    showMessage(`Lead créé avec succès ! ID: ${result.leadId}`, 'success');
                    
                    // Afficher les données extraites
                    const resultsDiv = document.getElementById('cvResults');
                    const extractedDataDiv = document.getElementById('extractedData');
                    
                    let dataHtml = '<ul class="space-y-1">';
                    Object.entries(result.extractedData).forEach(([key, value]) => {
                        if (value) {
                            dataHtml += `<li><strong>${key}:</strong> ${value}</li>`;
                        }
                    });
                    dataHtml += '</ul>';
                    
                    extractedDataDiv.innerHTML = dataHtml;
                    resultsDiv.classList.remove('hidden');
                    
                    // Réinitialiser le formulaire
                    setTimeout(() => {
                        currentFile = null;
                        selectedFile.classList.add('hidden');
                        resultsDiv.classList.add('hidden');
                        fileInput.value = '';
                    }, 5000);
                } else {
                    showMessage(`Erreur : ${result.error}`, 'error');
                }
            } catch (error) {
                showMessage('Erreur de connexion au serveur.', 'error');
            } finally {
                // Masquer le spinner
                btnText.textContent = 'Analyser le CV et créer le Lead';
                btnSpinner.classList.add('hidden');
                processCvBtn.disabled = false;
            }
        });

        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        function showMessage(message, type) {
            const container = document.getElementById('messageContainer');
            const alertClass = type === 'success' ? 'bg-green-100 border-green-400 text-green-700' : 'bg-red-100 border-red-400 text-red-700';
            
            container.innerHTML = `
                <div class="${alertClass} px-4 py-3 rounded border">
                    ${message}
                </div>
            `;
            
            setTimeout(() => {
                container.innerHTML = '';
            }, 5000);
        }
    </script>

    <!-- JavaScript pour la gestion du formulaire manuel -->
    <script src="js/lead-form.js"></script>

</body>
</html>
