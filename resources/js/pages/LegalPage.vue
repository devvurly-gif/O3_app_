<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import axios from 'axios'

// Textes résumés d'après docs/legal/contrat-services-saas.md. Le contrat signé prévaut.
// À faire relire par un juriste avant toute modification de fond.

interface Publisher {
  name?: string
  legal_form?: string
  address?: string
  city?: string
  phone?: string
  email?: string
  ice?: string
  rc?: string
  if?: string
  patente?: string
}

const route = useRoute()
const publisher = ref<Publisher>({})

onMounted(async () => {
  try {
    const { data } = await axios.get('/api/central/register/publisher')
    publisher.value = data
  } catch {
    // La page reste lisible sans l'identité.
  }
})

const contact = computed(() => publisher.value.email || 'support@o3app.ma')

const identity = computed(() =>
  [
    ['Raison sociale', publisher.value.name],
    ['Forme juridique', publisher.value.legal_form],
    ['Siège social', [publisher.value.address, publisher.value.city].filter(Boolean).join(', ')],
    ['RC', publisher.value.rc],
    ['ICE', publisher.value.ice],
    ['Identifiant fiscal', publisher.value.if],
    ['Patente', publisher.value.patente],
    ['Téléphone', publisher.value.phone],
    ['E-mail', contact.value],
  ].filter(([, value]) => value),
)

type Section = { title: string; text: string[] }

const documents = computed<Record<string, { title: string; sections: Section[] }>>(() => ({
  cgs: {
    title: 'Conditions générales de service',
    sections: [
      {
        title: '1. Objet',
        text: [
          'O3 App est un logiciel de gestion commerciale accessible en ligne. Chaque client dispose de son espace, sur son propre sous-domaine.',
          'Les présentes conditions s’appliquent à l’inscription et à l’essai. Un client abonné signe un contrat de services, qui prévaut en cas de différence.',
        ],
      },
      {
        title: '2. Essai gratuit',
        text: ['L’essai dure 14 jours, sans carte bancaire. À son terme, l’accès se poursuit avec un abonnement.'],
      },
      {
        title: '3. Tarifs et paiement',
        text: [
          'Les tarifs sont ceux affichés sur la page Tarifs, en dirhams hors taxes ; la TVA au taux légal s’y ajoute. Des frais de mise en service peuvent s’appliquer.',
          'La facturation est émise d’avance. Le paiement se fait par virement, au délai indiqué sur la facture ou au contrat.',
          'En cas de retard persistant après mise en demeure, l’accès peut être suspendu puis le contrat résilié. Toute révision de tarif est annoncée au moins 60 jours avant le renouvellement.',
        ],
      },
      {
        title: '4. Durée et résiliation',
        text: [
          'La durée, le renouvellement et le préavis sont fixés au contrat. Chaque partie peut résilier en cas de manquement grave resté sans correction 30 jours après mise en demeure.',
        ],
      },
      {
        title: '5. Obligations du client',
        text: [
          'Le client protège ses identifiants, signale sans délai tout accès suspect, fournit des informations exactes et utilise le service dans le respect de la loi.',
        ],
      },
      {
        title: '6. Données et fin de contrat',
        text: [
          'Les données du client lui appartiennent. Dans les 30 jours suivant la fin du contrat, un export lui est mis à disposition ; ses données sont ensuite supprimées, puis les sauvegardes au plus tard 90 jours après la fin du contrat.',
        ],
      },
      {
        title: '7. Disponibilité et support',
        text: [
          'Le service évolue en continu et peut être interrompu pour maintenance. Les niveaux de service et les délais de support sont ceux du contrat signé.',
        ],
      },
      {
        title: '8. Droit applicable',
        text: [
          'Le droit marocain s’applique. Les parties recherchent d’abord une solution amiable ; à défaut, le tribunal de commerce du siège de l’éditeur est compétent.',
        ],
      },
    ],
  },
  privacy: {
    title: 'Politique de confidentialité',
    sections: [
      {
        title: '1. Qui est responsable',
        text: [
          'Pour les données d’inscription et la visite du site, l’éditeur d’O3 App est responsable du traitement.',
          'Pour les données qu’un client saisit dans son espace (ses clients, fournisseurs, ventes), le client est responsable et O3 App agit comme sous-traitant, selon la loi 09-08.',
        ],
      },
      {
        title: '2. Données collectées',
        text: [
          'À l’inscription : raison sociale, sous-domaine, nom, e-mail, téléphone et mot de passe (conservé sous forme hachée).',
          'À l’usage : journaux d’accès et données saisies dans l’espace du client.',
          'Sur le site : des statistiques de fréquentation par Google Analytics, qui dépose des cookies et traite ces informations sur les serveurs de Google, y compris hors du Maroc.',
        ],
      },
      {
        title: '3. Pourquoi',
        text: ['Créer et sécuriser les comptes, fournir le service, répondre au support, facturer et mesurer la fréquentation. Les données des clients ne sont pas exploitées à des fins commerciales propres.'],
      },
      {
        title: '4. Hébergement et conservation',
        text: [
          'Les données des espaces clients sont hébergées dans l’Union européenne. Elles sont conservées pendant la durée du contrat, puis supprimées comme décrit dans les conditions de service.',
        ],
      },
      {
        title: '5. Vos droits',
        text: [
          `Vous pouvez demander l’accès, la rectification, l’opposition et la suppression de vos données en écrivant à ${contact.value}. Si vos données figurent dans l’espace d’une entreprise cliente, adressez-vous à elle ; nous l’aidons à répondre.`,
          'Vous pouvez aussi saisir la CNDP, l’autorité marocaine de protection des données.',
        ],
      },
    ],
  },
  mentions: {
    title: 'Mentions légales',
    sections: [
      {
        title: 'Hébergement',
        text: ['DigitalOcean, centre de données dans l’Union européenne.'],
      },
      {
        title: 'Propriété intellectuelle',
        text: ['La marque, les textes et le logiciel O3 App ne peuvent être reproduits sans autorisation écrite de l’éditeur.'],
      },
    ],
  },
}))

const doc = computed(() => documents.value[String(route.params.doc)] ?? documents.value.mentions)
</script>

<template>
  <div class="min-h-screen bg-white text-gray-800">
    <header class="border-b border-gray-200">
      <div class="max-w-3xl mx-auto px-4 h-16 flex items-center justify-between">
        <a href="/landing" class="text-xl font-bold text-gray-900">O3 <span class="text-orange-600">App</span></a>
        <nav class="flex gap-4 text-sm">
          <a href="/legal/cgs" class="hover:underline">CGS</a>
          <a href="/legal/privacy" class="hover:underline">Confidentialité</a>
          <a href="/legal/mentions" class="hover:underline">Mentions légales</a>
        </nav>
      </div>
    </header>

    <main class="max-w-3xl mx-auto px-4 py-10">
      <h1 class="text-3xl font-bold text-gray-900">{{ doc.title }}</h1>

      <section class="mt-8">
        <h2 class="text-lg font-semibold text-gray-900">Éditeur</h2>
        <dl class="mt-2 grid gap-x-6 gap-y-1 sm:grid-cols-[12rem_1fr] text-sm">
          <template v-for="[label, value] in identity" :key="label">
            <dt class="text-gray-500">{{ label }}</dt>
            <dd>{{ value }}</dd>
          </template>
        </dl>
      </section>

      <section v-for="section in doc.sections" :key="section.title" class="mt-8">
        <h2 class="text-lg font-semibold text-gray-900">{{ section.title }}</h2>
        <p v-for="paragraph in section.text" :key="paragraph" class="mt-2 leading-relaxed">{{ paragraph }}</p>
      </section>
    </main>
  </div>
</template>
