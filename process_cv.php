<?php
require_once 'config.php';
require_once 'cv_parser.php';

// Vérifier que l'utilisateur est authentifié
if (!isset($_SESSION['access_token'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Non authentifié']);
    exit;
}

// Vérifier que c'est une requête POST avec un fichier
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['cv_file'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Fichier CV manquant']);
    exit;
}

$uploadedFile = $_FILES['cv_file'];

// Vérifier les erreurs d'upload
if ($uploadedFile['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'Erreur lors de l\'upload du fichier']);
    exit;
}

// Vérifier le type de fichier
$allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $uploadedFile['tmp_name']);
finfo_close($finfo);

if (!in_array($mimeType, $allowedTypes)) {
    echo json_encode(['success' => false, 'error' => 'Type de fichier non supporté']);
    exit;
}

try {
    // Parser le CV avec la nouvelle structure alignée Salesforce
    $parser = new CVParser();
    $extractedData = $parser->parseCV($uploadedFile['tmp_name'], $uploadedFile['name']);
    
    if (!$extractedData) {
        echo json_encode(['success' => false, 'error' => 'Impossible d\'extraire les données du CV']);
        exit;
    }
    
    $leadData = [
        'Salutation' => !empty($extractedData['Salutation']) ? $extractedData['Salutation'] : null,
        'FirstName' => !empty($extractedData['FirstName']) ? substr(trim($extractedData['FirstName']), 0, 40) : null,
        'LastName' => !empty($extractedData['LastName']) ? substr(trim($extractedData['LastName']), 0, 80) : 'CV Candidat',
        'Company' => !empty($extractedData['Company']) ? substr(trim($extractedData['Company']), 0, 255) : 'Recherche d\'emploi',
        'Email' => !empty($extractedData['Email']) ? trim($extractedData['Email']) : null,
        'Phone' => !empty($extractedData['Phone']) ? trim($extractedData['Phone']) : null,
        'Status' => 'New',
        'Website' => !empty($extractedData['Website']) ? substr(trim($extractedData['Website']), 0, 255) : null,
        'LinkedIn_Profile__c' => !empty($extractedData['LinkedIn_Profile__c']) ? substr(trim($extractedData['LinkedIn_Profile__c']), 0, 255) : null,
        'Skills__c' => !empty($extractedData['Skills__c']) ? $extractedData['Skills__c'] : null,
        'Education_Level__c' => !empty($extractedData['Education_Level__c']) ? $extractedData['Education_Level__c'] : null,
        'Years_of_Experience__c' => !empty($extractedData['Years_of_Experience__c']) ? $extractedData['Years_of_Experience__c'] : null,
        'LeadSource' => 'CV Upload'
    ];
    
    $addressParts = [];
    if (!empty($extractedData['Street'])) $addressParts[] = trim($extractedData['Street']);
    if (!empty($extractedData['City'])) $addressParts[] = trim($extractedData['City']);
    if (!empty($extractedData['State'])) $addressParts[] = trim($extractedData['State']);
    if (!empty($extractedData['PostalCode'])) $addressParts[] = trim($extractedData['PostalCode']);
    if (!empty($extractedData['Country'])) $addressParts[] = trim($extractedData['Country']);
    
    if (!empty($addressParts)) {
        $leadData['Street'] = implode(', ', $addressParts);
        $leadData['City'] = !empty($extractedData['City']) ? trim($extractedData['City']) : null;
        $leadData['State'] = !empty($extractedData['State']) ? trim($extractedData['State']) : null;
        $leadData['PostalCode'] = !empty($extractedData['PostalCode']) ? trim($extractedData['PostalCode']) : null;
        $leadData['Country'] = !empty($extractedData['Country']) ? trim($extractedData['Country']) : null;
    }
    
    $description = "Lead créé automatiquement à partir d'un CV";
    if (!empty($extractedData['extracted_skills']) && is_array($extractedData['extracted_skills'])) {
        $skills = array_filter($extractedData['extracted_skills']);
        if (!empty($skills)) {
            $description .= "\n\nCompétences détectées (" . count($skills) . "): " . implode(', ', array_slice($skills, 0, 20));
        }
    }
    if (!empty($extractedData['extracted_experience']) && is_array($extractedData['extracted_experience'])) {
        $experiences = array_filter($extractedData['extracted_experience']);
        if (!empty($experiences)) {
            $description .= "\n\nExpériences: " . implode(' | ', array_slice($experiences, 0, 3));
        }
    }
    if (!empty($extractedData['extracted_education']) && is_array($extractedData['extracted_education'])) {
        $education = array_filter($extractedData['extracted_education']);
        if (!empty($education)) {
            $description .= "\n\nFormation: " . implode(' | ', array_slice($education, 0, 2));
        }
    }
    $leadData['Description'] = substr($description, 0, 32000);
    
    // Créer le lead dans Salesforce
    $accessToken = $_SESSION['access_token'];
    $instanceUrl = $_SESSION['instance_url'];
    $apiUrl = $instanceUrl . '/services/data/' . SalesforceConfig::API_VERSION . '/sobjects/Lead/';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($leadData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 201) {
        $responseData = json_decode($response, true);
        $leadId = $responseData['id'];
        
        $jobApplicationId = null;
        if (!empty($_POST['job_position_id'])) {
            $jobApplicationId = createJobApplication($leadId, $_POST['job_position_id'], $extractedData);
        }
        
        echo json_encode([
            'success' => true,
            'leadId' => $leadId,
            'jobApplicationId' => $jobApplicationId,
            'message' => 'Lead créé avec succès à partir du CV',
            'extractedData' => [
                'FirstName' => $extractedData['FirstName'] ?? '',
                'LastName' => $extractedData['LastName'] ?? '',
                'Email' => $extractedData['Email'] ?? '',
                'Phone' => $extractedData['Phone'] ?? '',
                'Company' => $extractedData['Company'] ?? '',
                'City' => $extractedData['City'] ?? '',
                'Country' => $extractedData['Country'] ?? '',
                'Website' => $extractedData['Website'] ?? '',
                'skills_found' => !empty($extractedData['extracted_skills']) ? count($extractedData['extracted_skills']) : 0
            ],
            'salesforceData' => $leadData
        ]);
    } else {
        $errorData = json_decode($response, true);
        $errorMessage = 'Erreur lors de la création du lead';
        $errorDetails = [];
        
        if ($errorData && is_array($errorData)) {
            foreach ($errorData as $error) {
                if (isset($error['message'])) {
                    $errorDetails[] = $error['message'];
                }
                if (isset($error['errorCode'])) {
                    $errorDetails[] = 'Code: ' . $error['errorCode'];
                }
                if (isset($error['fields'])) {
                    $errorDetails[] = 'Champs: ' . implode(', ', $error['fields']);
                }
            }
            if (!empty($errorDetails)) {
                $errorMessage = implode(' | ', $errorDetails);
            }
        }
        
        echo json_encode([
            'success' => false,
            'error' => $errorMessage,
            'extractedData' => $extractedData, // Pour debugging
            'debug' => [
                'httpCode' => $httpCode,
                'response' => $response,
                'sentData' => $leadData
            ]
        ]);
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Erreur lors du traitement : ' . $e->getMessage(),
        'debug' => [
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    ]);
} finally {
    // Nettoyer le fichier temporaire
    if (file_exists($uploadedFile['tmp_name'])) {
        unlink($uploadedFile['tmp_name']);
    }
}

function createJobApplication($leadId, $jobPositionId, $extractedData) {
    $jobAppData = [
        'Lead__c' => $leadId,
        'Job_Position__c' => $jobPositionId,
        'Application_Date__c' => date('Y-m-d'),
        'Application_Method__c' => 'CV Upload',
        'Status__c' => 'New',
        'CV_File_Name__c' => $_FILES['cv_file']['name'] ?? '',
        'Skills_Match__c' => !empty($extractedData['extracted_skills']) ? 
            implode(', ', array_slice($extractedData['extracted_skills'], 0, 20)) : '',
        'Source_Details__c' => 'Candidature automatique via parsing CV'
    ];
    
    // Basic validation for required fields
    if (empty($jobAppData['Lead__c']) || empty($jobAppData['Job_Position__c'])) {
        return null;
    }
    
    // Truncate fields to Salesforce limits
    $jobAppData['CV_File_Name__c'] = substr($jobAppData['CV_File_Name__c'], 0, 255);
    $jobAppData['Skills_Match__c'] = substr($jobAppData['Skills_Match__c'], 0, 32000);
    $jobAppData['Source_Details__c'] = substr($jobAppData['Source_Details__c'], 0, 255);
    
    $accessToken = $_SESSION['access_token'];
    $instanceUrl = $_SESSION['instance_url'];
    $apiUrl = $instanceUrl . '/services/data/' . SalesforceConfig::API_VERSION . '/sobjects/Job_Application__c/';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($jobAppData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 201) {
        $responseData = json_decode($response, true);
        return $responseData['id'];
    }
    
    return null;
}
?>
