<?php

class CVParser {
    
    public function parseCV($filePath, $fileName) {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        
        switch ($extension) {
            case 'pdf':
                return $this->parsePDF($filePath);
            case 'doc':
            case 'docx':
                return $this->parseWord($filePath);
            default:
                throw new Exception('Format de fichier non supporté');
        }
    }
    
    private function parsePDF($filePath) {
        if (shell_exec('which pdftotext')) {
            $output = shell_exec("pdftotext '$filePath' -");
            return $this->extractDataFromText($output);
        }
        
        throw new Exception('pdftotext non disponible. Installez poppler-utils.');
    }
    
    private function parseWord($filePath) {
        if (shell_exec('which antiword')) {
            $output = shell_exec("antiword '$filePath'");
            if ($output) {
                return $this->extractDataFromText($output);
            }
        }
        
        if (pathinfo($filePath, PATHINFO_EXTENSION) === 'docx') {
            return $this->parseDocx($filePath);
        }
        
        throw new Exception('Impossible de lire le fichier Word. Installez antiword ou utilisez un PDF.');
    }
    
    private function parseDocx($filePath) {
        $zip = new ZipArchive();
        if ($zip->open($filePath) === TRUE) {
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            
            if ($xml) {
                $text = strip_tags($xml);
                $text = preg_replace('/\s+/', ' ', $text);
                return $this->extractDataFromText($text);
            }
        }
        
        throw new Exception('Impossible de lire le fichier DOCX');
    }
    
    private function extractDataFromText($text) {
        $data = [
            'Salutation' => '',
            'FirstName' => '',
            'LastName' => '',
            'Company' => '',
            'Email' => '',
            'Phone' => '',
            'Status' => 'New',
            'Website' => '',
            'LinkedIn_Profile__c' => '',
            'Skills__c' => '',
            'Education_Level__c' => '',
            'Years_of_Experience__c' => null,
            // Address fields (compound field)
            'Street' => '',
            'City' => '',
            'State' => '',
            'PostalCode' => '',
            'Country' => '',
            // Internal processing fields
            'extracted_skills' => [],
            'extracted_experience' => [],
            'extracted_education' => []
        ];
        
        // Nettoyer le texte
        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);
        
        $this->extractWithMultipleStrategies($text, $data);
        
        $this->processSkillsForSalesforce($data);
        $this->processEducationForSalesforce($data);
        $this->processExperienceForSalesforce($data);
        
        return $data;
    }
    
    private function extractWithMultipleStrategies($text, &$data) {
        // Analyser la structure du CV
        $cvStructure = $this->analyzeCVStructure($text);
        
        $this->extractBasicInfo($text, $data);
        
        $nameStrategies = [
            ['strategy' => $this->extractNameStrategy1($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy2($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy3($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy4($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy5($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy6($text, $cvStructure), 'confidence' => 0],
            ['strategy' => $this->extractNameStrategy7($text, $cvStructure), 'confidence' => 0]
        ];
        
        // Calculer le score de confiance pour chaque stratégie
        foreach ($nameStrategies as &$strategy) {
            if ($strategy['strategy'] !== null) {
                $strategy['confidence'] = $this->calculateNameConfidence($strategy['strategy'], $text);
            }
        }
        
        // Choisir la meilleure extraction de nom
        $bestName = $this->chooseBestNameExtraction($nameStrategies);
        if ($bestName) {
            $data['FirstName'] = $bestName['FirstName'];
            $data['LastName'] = $bestName['LastName'];
            $data['Salutation'] = $bestName['Salutation'];
        }
        
        // Extraire l'entreprise avec plusieurs approches
        $this->extractCompanyAdaptive($text, $cvStructure, $data);
        
        // Extraire l'adresse
        $this->extractAddressAdaptive($text, $cvStructure, $data);
        
        $this->extractSkillsAdaptive($text, $cvStructure, $data);
        $this->extractEducationAdaptive($text, $cvStructure, $data);
        $this->extractExperienceAdaptive($text, $cvStructure, $data);
    }
    
    private function extractNameStrategy1($text, $structure) {
        $lines = explode("\n", $text);
        
        // Analyser les 3 premières lignes non-vides
        $nonEmptyLines = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                $nonEmptyLines[] = $line;
            }
            if (count($nonEmptyLines) >= 3) break;
        }
        
        foreach ($nonEmptyLines as $line) {
            // Vérifier que ce n'est pas une ligne avec des informations de contact
            if (preg_match('/@|www\.|http|\+?\d{2,}|\d{3,}/', $line)) continue;
            
            // Vérifier que c'est un nom potentiel
            if (preg_match('/^[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+(?:\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)+$/u', $line)) {
                $words = preg_split('/\s+/', $line);
                if (count($words) >= 2 && count($words) <= 4) {
                    return $this->processNameString($line);
                }
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy2($text, $structure) {
        $patterns = [
            '/(nom|name|prénom|firstname|lastname|full\s*name|nom\s*complet):\s*([a-zA-ZÀ-ÿ\s\-\'\.]{3,50})/iu',
            '/^([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)/mu',
            '/([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)(?:\s*\n|\s*$)/mu'
        ];
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $nameString = isset($matches[2]) ? $matches[2] : $matches[1];
                $result = $this->processNameString($nameString);
                if ($result && !empty($result['FirstName']) && !empty($result['LastName'])) {
                    return $result;
                }
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy3($text, $structure) {
        if (!preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $text, $emailMatch)) {
            return null;
        }
        
        $emailPos = strpos($text, $emailMatch[1]);
        $beforeEmail = substr($text, 0, $emailPos);
        $lines = array_reverse(explode("\n", $beforeEmail));
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strlen($line) < 3) continue;
            
            if (preg_match('/^[a-zA-ZÀ-ÿ\s\-\'\.]{3,50}$/u', $line)) {
                $words = preg_split('/\s+/', $line);
                if (count($words) >= 2 && count($words) <= 4) {
                    return $this->processNameString($line);
                }
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy4($text, $structure) {
        $lines = explode("\n", $text);
        
        // Chercher dans les 5 premières lignes
        for ($i = 0; $i < min(5, count($lines)); $i++) {
            $line = trim($lines[$i]);
            if (empty($line)) continue;
            
            // Ignorer les lignes avec des mots-clés non-nom
            if (preg_match('/(cv|curriculum|vitae|resume|profil|contact|adresse|email|téléphone|phone)/i', $line)) continue;
            
            // Si la ligne contient 2-3 mots capitalisés
            if (preg_match('/^([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+(?:\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+){1,2})$/u', $line, $matches)) {
                return $this->processNameString($matches[1]);
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy5($text, $structure) {
        // Chercher des noms dans un contexte de présentation
        $patterns = [
            '/je\s+suis\s+([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)/iu',
            '/my\s+name\s+is\s+([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)/iu',
            '/([A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)\s*,?\s*\d+\s+ans/iu'
        ];
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                return $this->processNameString($matches[1]);
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy6($text, $structure) {
        // Chercher dans les patterns de métadonnées
        $metaPatterns = [
            '/(?:nom\s*complet|full\s*name|candidat|candidate):\s*([a-zA-ZÀ-ÿ\s\-\'\.]{3,50})/iu',
            '/(?:prénom\s*et\s*nom|first\s*and\s*last\s*name):\s*([a-zA-ZÀ-ÿ\s\-\'\.]{3,50})/iu',
            '/(?:identité|identity):\s*([a-zA-ZÀ-ÿ\s\-\'\.]{3,50})/iu'
        ];
        
        foreach ($metaPatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                return $this->processNameString($matches[1]);
            }
        }
        
        return null;
    }
    
    private function extractNameStrategy7($text, $structure) {
        $lines = explode("\n", $text);
        
        // Analyser les 8 premières lignes non-vides
        $candidateLines = [];
        $lineCount = 0;
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || $lineCount >= 8) continue;
            
            // Ignorer les lignes trop longues (probablement pas un nom)
            if (strlen($line) > 60) continue;
            
            // Ignorer les lignes avec des caractères suspects
            if (preg_match('/[@#$%^&*()_+=\[\]{}|\\:";\'<>?,./]/', $line)) continue;
            
            // Ignorer les mots-clés évidents
            if (preg_match('/(curriculum|vitae|resume|cv|profil|profile|contact|adresse|address|email|téléphone|phone|mobile|linkedin|github|website)/i', $line)) continue;
            
            $candidateLines[] = $line;
            $lineCount++;
        }
        
        // Analyser chaque ligne candidate
        foreach ($candidateLines as $line) {
            // Vérifier si c'est un nom potentiel
            if (preg_match('/^[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+(?:\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)+$/u', $line)) {
                $words = preg_split('/\s+/', $line);
                // Accepter 2-4 mots pour un nom complet
                if (count($words) >= 2 && count($words) <= 4) {
                    return $this->processNameString($line);
                }
            }
        }
        
        return null;
    }
    
    private function processNameString($nameString) {
        // Nettoyer la chaîne
        $nameString = preg_replace('/\s+/', ' ', trim($nameString));
        $nameString = preg_replace('/[^\p{L}\s\-\'\.]/u', '', $nameString); // Garder seulement les lettres, espaces, tirets, apostrophes et points
        
        $result = [
            'FirstName' => '',
            'LastName' => '',
            'Salutation' => ''
        ];
        
        // Détecter et extraire la civilité
        $salutations = ['M\.', 'Mr\.', 'Monsieur', 'Mme', 'Madame', 'Ms\.', 'Miss', 'Dr\.', 'Docteur', 'Prof\.', 'Professeur'];
        foreach ($salutations as $sal) {
            if (preg_match('/^' . $sal . '\s+(.+)/i', $nameString, $matches)) {
                $result['Salutation'] = $this->normalizeSalutation(str_replace('.', '', $sal));
                $nameString = trim($matches[1]);
                break;
            }
        }
        
        // Séparer prénom et nom
        $nameParts = preg_split('/\s+/', $nameString);
        $nameParts = array_filter($nameParts, function($part) {
            return strlen(trim($part)) > 0;
        });
        
        if (count($nameParts) >= 2) {
            // Premier mot = prénom, le reste = nom de famille
            $result['FirstName'] = $this->formatName($nameParts[0]);
            $result['LastName'] = $this->formatName(implode(' ', array_slice($nameParts, 1)));
        } else if (count($nameParts) == 1) {
            // Si un seul mot, considérer comme nom de famille
            $result['LastName'] = $this->formatName($nameParts[0]);
            $result['FirstName'] = ''; // Laisser vide plutôt que mettre "Prénom"
        }
        
        return $result;
    }
    
    private function chooseBestNameExtraction($strategies) {
        $validStrategies = array_filter($strategies, function($s) { 
            return $s['strategy'] !== null && $s['confidence'] > 0; 
        });
        
        if (empty($validStrategies)) return null;
        
        // Trier par score de confiance décroissant
        usort($validStrategies, function($a, $b) {
            return $b['confidence'] - $a['confidence'];
        });
        
        return $validStrategies[0]['strategy'];
    }
    
    private function calculateNameConfidence($nameResult, $text) {
        if (!$nameResult || empty($nameResult['FirstName']) || empty($nameResult['LastName'])) {
            return 0;
        }
        
        $confidence = 50; // Score de base
        
        // Bonus si les deux noms sont présents
        if (!empty($nameResult['FirstName']) && !empty($nameResult['LastName'])) {
            $confidence += 20;
        }
        
        // Bonus si les noms ont une longueur raisonnable
        $firstNameLen = strlen($nameResult['FirstName']);
        $lastNameLen = strlen($nameResult['LastName']);
        
        if ($firstNameLen >= 2 && $firstNameLen <= 20 && $lastNameLen >= 2 && $lastNameLen <= 30) {
            $confidence += 15;
        }
        
        // Bonus si les noms sont bien formatés (première lettre majuscule)
        if (preg_match('/^[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ]/', $nameResult['FirstName']) && 
            preg_match('/^[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ]/', $nameResult['LastName'])) {
            $confidence += 10;
        }
        
        // Malus si les noms contiennent des mots suspects
        $suspiciousWords = ['candidat', 'cv', 'resume', 'profil', 'contact', 'email', 'phone', 'mobile'];
        foreach ($suspiciousWords as $word) {
            if (stripos($nameResult['FirstName'] . ' ' . $nameResult['LastName'], $word) !== false) {
                $confidence -= 30;
            }
        }
        
        return max(0, min(100, $confidence));
    }
    
    private function extractCompanyAdaptive($text, $structure, &$data) {
        $companyPatterns = [
            '/(chez|at|company:?|entreprise:?|société:?)\s+([a-zA-Z0-9\s&\.,\-]+)/i',
            '/(employeur|employer|travaille\s+chez):?\s+([a-zA-Z0-9\s&\.,\-]+)/i',
            '/(expérience\s+at|expérience\s+chez):?\s+([a-zA-Z0-9\s&\.,\-]+)/i',
            '/([A-Z][a-zA-Z0-9\s&\.,\-]{2,30})\s*-\s*(développeur|ingénieur|manager|consultant)/i'
        ];
        
        foreach ($companyPatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $company = trim($matches[2] ?? $matches[1]);
                $company = preg_replace('/[^\w\s&\.,\-]/', '', $company);
                $company = preg_replace('/\s+/', ' ', $company);
                $company = ucwords(strtolower($company));
                
                if (strlen($company) > 2 && strlen($company) <= 100) {
                    $data['Company'] = $company;
                    return;
                }
            }
        }
        
        // Valeur par défaut plus intelligente
        $data['Company'] = 'À définir';
    }
    
    private function extractAddressAdaptive($text, $structure, &$data) {
        // Ville
        if (preg_match('/(ville|city|résidence):?\s+([a-zA-Z\s\-\']+)/i', $text, $matches)) {
            $data['City'] = ucwords(strtolower(trim($matches[2])));
        }
        
        // Code postal
        if (preg_match('/\b(\d{5}|\d{5}-\d{4}|[A-Z]\d[A-Z]\s?\d[A-Z]\d)\b/', $text, $matches)) {
            $data['PostalCode'] = $matches[1];
        }
        
        // Pays
        $countries = ['France', 'Canada', 'Belgique', 'Suisse', 'Luxembourg'];
        foreach ($countries as $country) {
            if (stripos($text, $country) !== false) {
                $data['Country'] = $country;
                break;
            }
        }
    }
    
    private function extractSkillsAdaptive($text, $structure, &$data) {
        $skillsPatterns = [
            // Technical skills sections
            '/(compétences?\s*techniques?|technical\s*skills?|technologies?):?\s*([^\.]+)/i',
            '/(langages?|languages?|programmation|programming):?\s*([^\.]+)/i',
            '/(outils?|tools?|logiciels?|software):?\s*([^\.]+)/i',
            // Skills in lists
            '/(?:^|\n)\s*[-•*]\s*([A-Za-z0-9\+\#\.\s]{2,30})(?:\s*[-•*]|\n|$)/m'
        ];
        
        $skills = [];
        
        foreach ($skillsPatterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[1] as $match) {
                    $skillsText = trim($match);
                    // Split by common separators
                    $individualSkills = preg_split('/[,;|•\-\n]/', $skillsText);
                    foreach ($individualSkills as $skill) {
                        $skill = trim($skill);
                        if (strlen($skill) > 1 && strlen($skill) < 30) {
                            $skills[] = $skill;
                        }
                    }
                }
            }
        }
        
        // Common technical skills detection
        $commonSkills = [
            'PHP', 'JavaScript', 'Python', 'Java', 'C++', 'C#', 'HTML', 'CSS', 'SQL',
            'React', 'Angular', 'Vue', 'Node.js', 'Laravel', 'Django', 'Spring',
            'MySQL', 'PostgreSQL', 'MongoDB', 'Redis', 'Docker', 'Git', 'AWS',
            'Azure', 'Linux', 'Windows', 'MacOS', 'Photoshop', 'Illustrator'
        ];
        
        foreach ($commonSkills as $skill) {
            if (stripos($text, $skill) !== false) {
                $skills[] = $skill;
            }
        }
        
        $data['extracted_skills'] = array_unique($skills);
    }
    
    private function extractEducationAdaptive($text, $structure, &$data) {
        $educationPatterns = [
            '/(formation|education|études|diplôme|degree):?\s*([^\.]+)/i',
            '/(baccalauréat|bachelor|licence|master|doctorat|phd|bts|dut):?\s*([^\.]+)/i',
            '/(université|university|école|school|institut):?\s*([^\.]+)/i'
        ];
        
        $educationLevels = [];
        
        foreach ($educationPatterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[0] as $match) {
                    $educationLevels[] = trim($match);
                }
            }
        }
        
        $data['extracted_education'] = $educationLevels;
    }
    
    private function extractExperienceAdaptive($text, $structure, &$data) {
        $experiencePatterns = [
            '/(\d{4})\s*[-–]\s*(\d{4}|\w+)\s*[:|]\s*([^\.]+)/i',
            '/(expérience|experience):?\s*([^\.]+)/i',
            '/(\d+)\s*(ans?|years?)\s*(d\'?expérience|of\s*experience)/i'
        ];
        
        $experiences = [];
        $yearsOfExperience = 0;
        
        foreach ($experiencePatterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches)) {
                foreach ($matches[0] as $match) {
                    $experiences[] = trim($match);
                }
            }
        }
        
        // Try to extract years of experience
        if (preg_match('/(\d+)\s*(ans?|years?)\s*(d\'?expérience|of\s*experience)/i', $text, $matches)) {
            $yearsOfExperience = intval($matches[1]);
        }
        
        $data['extracted_experience'] = $experiences;
        $data['Years_of_Experience__c'] = $yearsOfExperience > 0 ? $yearsOfExperience : null;
    }
    
    private function processSkillsForSalesforce(&$data) {
        if (!empty($data['extracted_skills'])) {
            // Limit to top 50 skills and format for Salesforce Long Text Area
            $topSkills = array_slice(array_unique($data['extracted_skills']), 0, 50);
            $data['Skills__c'] = implode(', ', $topSkills);
            
            // Ensure it fits in the field limit (32768 characters)
            if (strlen($data['Skills__c']) > 32000) {
                $data['Skills__c'] = substr($data['Skills__c'], 0, 32000) . '...';
            }
        }
    }
    
    private function processEducationForSalesforce(&$data) {
        if (!empty($data['extracted_education'])) {
            $educationText = implode(' | ', $data['extracted_education']);
            
            // Map to standard education levels
            $educationLevel = 'Other';
            if (stripos($educationText, 'doctorat') !== false || stripos($educationText, 'phd') !== false) {
                $educationLevel = 'Doctorate';
            } elseif (stripos($educationText, 'master') !== false) {
                $educationLevel = 'Master';
            } elseif (stripos($educationText, 'licence') !== false || stripos($educationText, 'bachelor') !== false) {
                $educationLevel = 'Bachelor';
            } elseif (stripos($educationText, 'bts') !== false || stripos($educationText, 'dut') !== false) {
                $educationLevel = 'Associate';
            } elseif (stripos($educationText, 'baccalauréat') !== false) {
                $educationLevel = 'High School';
            }
            
            $data['Education_Level__c'] = $educationLevel;
        }
    }
    
    private function processExperienceForSalesforce(&$data) {
        // Years of experience is already processed in extractExperienceAdaptive
        // Additional processing can be added here if needed
    }
    
    private function analyzeCVStructure($text) {
        $lines = explode("\n", $text);
        $structure = [
            'type' => 'unknown',
            'has_headers' => false,
            'first_line_is_name' => false,
            'contact_section' => false,
            'total_lines' => count($lines),
            'avg_line_length' => 0
        ];
        
        // Calculer la longueur moyenne des lignes
        $totalLength = 0;
        $nonEmptyLines = 0;
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                $totalLength += strlen($line);
                $nonEmptyLines++;
            }
        }
        $structure['avg_line_length'] = $nonEmptyLines > 0 ? $totalLength / $nonEmptyLines : 0;
        
        // Détecter si la première ligne ressemble à un nom
        if (count($lines) > 0) {
            $firstLine = trim($lines[0]);
            if (preg_match('/^[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+\s+[A-ZÀÁÂÃÄÅÆÇÈÉÊËÌÍÎÏÐÑÒÓÔÕÖ][a-zàáâãäåæçèéêëìíîïðñòóôõöøùúûüýþÿ]+)/u', $firstLine)) {
                $structure['first_line_is_name'] = true;
                $structure['type'] = 'name_first';
            }
        }
        
        // Détecter les sections de contact
        if (preg_match('/(contact|coordonnées|informations personnelles)/i', $text)) {
            $structure['contact_section'] = true;
        }
        
        // Détecter les en-têtes de sections
        if (preg_match_all('/(expérience|formation|compétences|education|experience|skills)/i', $text) > 2) {
            $structure['has_headers'] = true;
            $structure['type'] = 'structured';
        }
        
        return $structure;
    }
    
    private function normalizeSalutation($salutation) {
        $mapping = [
            'M.' => 'Mr.',
            'Monsieur' => 'Mr.',
            'Mme' => 'Ms.',
            'Madame' => 'Ms.',
            'Miss' => 'Ms.',
            'Dr.' => 'Dr.',
            'Docteur' => 'Dr.',
            'Prof.' => 'Prof.',
            'Professeur' => 'Prof.'
        ];
        
        return $mapping[$salutation] ?? $salutation;
    }
    
    private function formatName($name) {
        $name = trim($name);
        if (empty($name)) return '';
        
        // Gérer les noms composés avec tirets
        if (strpos($name, '-') !== false) {
            $parts = explode('-', $name);
            $formattedParts = array_map(function($part) {
                return ucfirst(strtolower(trim($part)));
            }, $parts);
            return implode('-', $formattedParts);
        }
        
        // Gérer les noms avec apostrophes
        if (strpos($name, "'") !== false) {
            $parts = explode("'", $name);
            $formattedParts = array_map(function($part) {
                return ucfirst(strtolower(trim($part)));
            }, $parts);
            return implode("'", $formattedParts);
        }
        
        // Cas standard
        return ucfirst(strtolower($name));
    }
    
    private function extractBasicInfo($text, &$data) {
        // Extraire l'email
        if (preg_match('/([a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/', $text, $matches)) {
            $data['Email'] = strtolower(trim($matches[1]));
        }
        
        // Extraire le téléphone
        $phonePatterns = [
            '/(?:\+33|0033|33)[\s\-\.]?[1-9](?:[\s\-\.]?\d{2}){4}/', // France
            '/(?:\+212|0212|212)[\s\-\.]?\d(?:[\s\-\.]?\d{2}){4}/', // Maroc
            '/(?:\+1|001|1)[\s\-\.]?\d{3}[\s\-\.]?\d{3}[\s\-\.]?\d{4}/', // USA/Canada
            '/(?:\+\d{1,3}[\s\-\.]?)?$$?\d{3}$$?[\s\-\.]?\d{3}[\s\-\.]?\d{4}/', // Format général
            '/(?:\+\d{1,3}[\s\-\.]?)?\d{2,3}[\s\-\.]?\d{2,3}[\s\-\.]?\d{2,3}[\s\-\.]?\d{2,3}/' // Format international
        ];
        
        foreach ($phonePatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $phone = preg_replace('/[^\d\+]/', '', $matches[0]);
                // Reformater le numéro
                if (strlen($phone) >= 10) {
                    $data['Phone'] = $matches[0];
                    break;
                }
            }
        }
        
        // Extraire LinkedIn
        $linkedinPatterns = [
            '/linkedin\.com\/in\/([a-zA-Z0-9\-]+)/',
            '/linkedin\.com\/profile\/view\?id=([a-zA-Z0-9\-]+)/',
            '/(linkedin|LinkedIn):?\s*([a-zA-Z0-9\-\.\/]+)/',
            '/Mon\s+Linkedin/i'
        ];
        
        foreach ($linkedinPatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                if (isset($matches[1]) && strpos($matches[0], 'linkedin.com') !== false) {
                    $data['LinkedIn_Profile__c'] = 'https://linkedin.com/in/' . $matches[1];
                } else {
                    $data['LinkedIn_Profile__c'] = trim($matches[0]);
                }
                break;
            }
        }
        
        // Extraire le site web
        $websitePatterns = [
            '/(https?:\/\/[a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}(?:\/[^\s]*)?)/',
            '/(www\.[a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}(?:\/[^\s]*)?)/',
            '/(portfolio|site|website):?\s*(https?:\/\/[a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,})/i'
        ];
        
        foreach ($websitePatterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $website = $matches[1];
                // Ignorer LinkedIn et email dans les URLs
                if (!preg_match('/(linkedin|gmail|yahoo|hotmail|outlook)/i', $website)) {
                    if (!preg_match('/^https?:\/\//', $website)) {
                        $website = 'http://' . $website;
                    }
                    $data['Website'] = $website;
                    break;
                }
            }
        }
    }
}
?>
