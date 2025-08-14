# 🚀 Salesforce CV Parser & Lead Manager

Un système complet de parsing de CV avec intégration Salesforce pour la création automatique de leads. Interface moderne avec drag & drop et extraction intelligente des données.

## ✨ Fonctionnalités

- **📄 Upload de CV** : Support PDF, DOC, DOCX avec drag & drop
- **🤖 Parsing intelligent** : Extraction automatique nom, email, téléphone, compétences
- **🔗 Intégration Salesforce** : Création automatique de leads avec OAuth/PKCE
- **📱 Interface moderne** : Design responsive avec Tailwind CSS
- **🔒 Authentification sécurisée** : OAuth 2.0 avec PKCE pour Salesforce
- **📊 Validation des données** : Nettoyage et validation avant envoi

## 🛠️ Technologies

### Frontend
- **Next.js 14** avec TypeScript
- **React 19** avec hooks modernes
- **Tailwind CSS** pour le styling
- **Radix UI** pour les composants
- **Lucide React** pour les icônes

### Backend
- **PHP 7.4+** pour l'API et l'authentification
- **Python 3.x** pour le parsing de CV
- **Salesforce API** pour la création de leads
- **cURL** pour les requêtes HTTP

## 📋 Prérequis

### Système
\`\`\`bash
# PHP 7.4+ avec extensions
sudo apt-get install php php-curl php-json php-session

# Python 3.x avec pip
sudo apt-get install python3 python3-pip

# Outils de parsing PDF/DOC
sudo apt-get install poppler-utils antiword

# Node.js 18+ (optionnel pour le frontend)
curl -fsSL https://deb.nodesource.com/setup_18.x | sudo -E bash -
sudo apt-get install -y nodejs
\`\`\`

### Salesforce Connected App
1. **Créer une Connected App** dans Salesforce Setup
2. **Activer OAuth Settings** avec ces paramètres :
   - Callback URL: `http://localhost:8000/callback.php`
   - Selected OAuth Scopes: `Full access (full)`, `Perform requests on your behalf at any time (refresh_token, offline_access)`
   - **✅ Require Proof Key for Code Exchange (PKCE)**
3. **Noter** : Client ID et Client Secret

## 🚀 Installation

### 1. Cloner le projet
\`\`\`bash
git clone https://github.com/votre-username/salesforce-cv-parser.git
cd salesforce-cv-parser
\`\`\`

### 2. Configuration Salesforce
Modifier `config.php` avec vos credentials :
\`\`\`php
const CLIENT_ID = 'VOTRE_CLIENT_ID';
const CLIENT_SECRET = 'VOTRE_CLIENT_SECRET';
const REDIRECT_URI = 'http://localhost:8000/callback.php';
\`\`\`

### 3. Installation des dépendances Python
\`\`\`bash
pip3 install -r requirements.txt
\`\`\`

### 4. Démarrer le serveur
\`\`\`bash
# Serveur PHP
php -S localhost:8000

# Ou utiliser le script
chmod +x start_server.sh
./start_server.sh
\`\`\`

### 5. Accéder à l'application
Ouvrir `http://localhost:8000` dans votre navigateur

## 📖 Utilisation

### 1. Authentification
- Cliquer sur "Se connecter avec Salesforce"
- Autoriser l'application dans Salesforce
- Redirection automatique après authentification

### 2. Upload de CV
- **Méthode 1** : Glisser-déposer le CV dans la zone
- **Méthode 2** : Cliquer pour sélectionner le fichier
- **Formats supportés** : PDF, DOC, DOCX (max 5MB)

### 3. Traitement automatique
- Parsing automatique des données
- Validation et nettoyage
- Création du lead dans Salesforce
- Affichage des données extraites

## 🏗️ Architecture

\`\`\`
salesforce-cv-parser/
├── 📁 Frontend (Next.js)
│   ├── app/
│   │   ├── page.tsx          # Interface principale
│   │   ├── layout.tsx        # Layout global
│   │   └── api/              # API routes
│   ├── components/           # Composants UI
│   └── public/              # Assets statiques
│
├── 📁 Backend (PHP)
│   ├── index.php            # Point d'entrée
│   ├── callback.php         # OAuth callback
│   ├── process_cv.php       # Traitement CV
│   ├── cv_parser.php        # Parser principal
│   ├── config.php           # Configuration
│   └── PKCEHelper.php       # OAuth PKCE
│
├── 📁 Scripts (Python)
│   ├── cv_parser.py         # Extraction texte
│   └── generate_test_cv.py  # Génération CV test
│
└── 📁 Configuration
    ├── composer.json        # Dépendances PHP
    ├── requirements.txt     # Dépendances Python
    └── package.json         # Dépendances Node.js
\`\`\`

## 🔧 Configuration avancée

### Variables d'environnement
Créer un fichier `.env` (optionnel) :
\`\`\`env
SALESFORCE_CLIENT_ID=your_client_id
SALESFORCE_CLIENT_SECRET=your_client_secret
SALESFORCE_REDIRECT_URI=http://localhost:8000/callback.php
\`\`\`

### Champs Salesforce personnalisés
Le système utilise ces champs Lead :
- `Skills__c` (Text Area Long)
- `Education_Level__c` (Picklist)
- `Years_of_Experience__c` (Number)
- `LinkedIn_Profile__c` (URL)

## 🐛 Dépannage

### Erreur "invalid code verifier"
\`\`\`bash
# Reset de la session OAuth
http://localhost:8000/index.php?reset_oauth=1
\`\`\`

### Erreur de parsing PDF
\`\`\`bash
# Vérifier poppler-utils
pdftotext -v

# Réinstaller si nécessaire
sudo apt-get install --reinstall poppler-utils
\`\`\`

### Erreur de permissions
\`\`\`bash
# Permissions sur le dossier
chmod -R 755 /var/www/html/salesforce-lead-manager/
\`\`\`

## 📊 Données extraites

Le parser extrait automatiquement :
- **👤 Identité** : Prénom, Nom, Civilité
- **📞 Contact** : Email, Téléphone, LinkedIn
- **📍 Adresse** : Ville, Pays, Code postal
- **💼 Professionnel** : Entreprise, Compétences, Expérience
- **🎓 Formation** : Niveau d'éducation, Diplômes

## 🤝 Contribution

1. Fork le projet
2. Créer une branche feature (`git checkout -b feature/AmazingFeature`)
3. Commit les changements (`git commit -m 'Add AmazingFeature'`)
4. Push vers la branche (`git push origin feature/AmazingFeature`)
5. Ouvrir une Pull Request

## 📝 Licence

Ce projet est sous licence MIT. Voir le fichier `LICENSE` pour plus de détails.

## 👨‍💻 Auteur

**Votre Nom**
- GitHub: [@votre-username](https://github.com/votre-username)
- LinkedIn: [Votre Profil](https://linkedin.com/in/votre-profil)

## 🙏 Remerciements

- [Salesforce](https://salesforce.com) pour l'API
- [Next.js](https://nextjs.org) pour le framework
- [Tailwind CSS](https://tailwindcss.com) pour le styling
- [Radix UI](https://radix-ui.com) pour les composants
