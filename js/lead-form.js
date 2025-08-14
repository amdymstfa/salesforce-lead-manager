document.addEventListener("DOMContentLoaded", () => {
  const form = document.getElementById("leadForm")
  const saveBtn = document.getElementById("saveBtn")
  const cancelBtn = document.getElementById("cancelBtn")
  const messageContainer = document.getElementById("messageContainer")
  const phoneInput = document.getElementById("phone")

  // Formatage automatique du numéro de téléphone
  if (phoneInput) {
    phoneInput.addEventListener("input", (e) => {
      let value = e.target.value.replace(/\D/g, "")
      if (value.length >= 6) {
        value = `(${value.slice(0, 3)})${value.slice(3, 7)}-${value.slice(7, 10)}`
      } else if (value.length >= 3) {
        value = `(${value.slice(0, 3)})${value.slice(3)}`
      }
      e.target.value = value
    })
  }

  // Gestion du bouton Cancel
  if (cancelBtn) {
    cancelBtn.addEventListener("click", () => {
      if (confirm("Êtes-vous sûr de vouloir annuler ? Toutes les données non sauvegardées seront perdues.")) {
        form.reset()
        showMessage("Formulaire réinitialisé", "info")
      }
    })
  }

  // Gestion de la soumission du formulaire
  if (form) {
    form.addEventListener("submit", (e) => {
      e.preventDefault()

      // Désactiver le bouton pendant l'envoi
      saveBtn.disabled = true
      saveBtn.textContent = "Envoi en cours..."

      // Préparer les données du formulaire
      const formData = new FormData(form)

      // Envoyer les données via AJAX
      fetch("create_lead.php", {
        method: "POST",
        body: formData,
      })
        .then((response) => response.json())
        .then((data) => {
          if (data.success) {
            showMessage(`✅ Lead créé avec succès ! ID: ${data.leadId}`, "success")
            form.reset()
          } else {
            showMessage(`❌ Erreur: ${data.error}`, "error")

            // Afficher les détails de debug si disponibles
            if (data.debug) {
              console.error("Debug info:", data.debug)
            }
          }
        })
        .catch((error) => {
          console.error("Erreur:", error)
          showMessage("❌ Erreur de connexion au serveur", "error")
        })
        .finally(() => {
          // Réactiver le bouton
          saveBtn.disabled = false
          saveBtn.textContent = "Save"
        })
    })
  }

  // Fonction pour afficher les messages
  function showMessage(message, type) {
    const alertClasses = {
      success: "bg-green-100 border-green-400 text-green-700",
      error: "bg-red-100 border-red-400 text-red-700",
      info: "bg-blue-100 border-blue-400 text-blue-700",
    }

    messageContainer.innerHTML = `
            <div class="border px-4 py-3 rounded ${alertClasses[type]} mb-4">
                ${message}
            </div>
        `

    // Faire disparaître le message après 5 secondes pour les succès
    if (type === "success") {
      setTimeout(() => {
        messageContainer.innerHTML = ""
      }, 5000)
    }
  }

  // Validation en temps réel des champs requis
  const requiredFields = form.querySelectorAll("[required]")
  requiredFields.forEach((field) => {
    field.addEventListener("blur", function () {
      if (!this.value.trim()) {
        this.classList.add("border-red-500")
      } else {
        this.classList.remove("border-red-500")
      }
    })
  })
})
