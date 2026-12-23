<template>
  <!-- Full height container with side-by-side layout -->
  <div class="flex h-screen bg-gray-100">
    <!-- Toast Notifications -->
    <Toast ref="toastRef" />

    <!-- Confirmation Dialog -->
    <ConfirmationDialog
      :is-open="showConfirmDialog"
      :title="pendingFileId ? 'Delete Document' : confirmDialogTitle"
      :message="pendingFileId ? 'Are you sure you want to delete this document? This action cannot be undone.' : confirmDialogMessage"
      :confirm-label="pendingFileId ? 'Delete' : (pendingAction === 'submit' ? 'Submit' : 'Save')"
      cancel-label="Cancel"
      :variant="pendingFileId ? 'danger' : confirmDialogVariant"
      @confirm="handleConfirm"
      @cancel="cancelDelete"
    />

    <!-- LEFT SIDE: SPT Filing Form (50%) -->
    <div class="w-1/2 overflow-y-auto flex flex-col bg-white">
      <div class="flex-1 space-y-1 p-2">
        <!-- Header with Case Info -->
        <div class="flex items-center justify-between mb-2">
          <div class="flex items-center space-x-1">
            <Button @click="viewCaseDetail" variant="secondary" class="text-xs px-2 py-1">← Back</Button>
            <h1 class="text-lg font-bold text-gray-900">{{ stageName }}</h1>
          </div>
        </div>

        <!-- Case Info Display (moved from bottom) -->
        <div class="bg-blue-50 p-2 rounded-lg border border-blue-200 mb-2">
          <div class="grid grid-cols-2 gap-2 text-xs">
            <div>
              <p class="text-gray-600 text-xs">Case #</p>
              <p class="font-bold text-sm text-gray-900">{{ caseNumber }}</p>
            </div>
            <div>
              <p class="text-gray-600 text-xs">Stage</p>
              <p class="font-bold text-sm text-gray-900">{{ stageId }} / 12</p>
            </div>
          </div>
        </div>

        <!-- Success Alert (in page, not toast) -->
        <Alert
          v-if="successMessage"
          type="success"
          title="Success"
          :message="successMessage"
        />
        
        <!-- Continue to Next Stage Button (Decision Stages: 4, 7, 10 - conditional based on continue_to_next_stage) -->
        <div v-if="[4, 7, 10].includes(stageId) && submissionComplete && computedNextStageId && formData.continue_to_next_stage" class="flex gap-1">
          <Button @click="continueToNextStage" variant="primary" class="text-xs px-2 py-1.5">
            Continue to Stage {{ computedNextStageId }} →
          </Button>
          <Button @click="viewCaseDetail" variant="secondary" class="text-xs px-2 py-1.5">
            View Case Detail
          </Button>
        </div>
        
        <!-- Continue to Next Stage Button (All other stages: automatic continue, no decision) -->
        <div v-if="![4, 7, 10, 12].includes(stageId) && submissionComplete && computedNextStageId" class="flex gap-1">
          <Button @click="continueToNextStage" variant="primary" class="text-xs px-2 py-1.5">
            Continue to Stage {{ computedNextStageId }} →
          </Button>
          <Button @click="viewCaseDetail" variant="secondary" class="text-xs px-2 py-1.5">
            View Case Detail
          </Button>
        </div>
        
        <div v-if="stageId === 1 && submissionComplete && preliminaryRequestAvailable" class="flex flex-wrap gap-2">
          <Button @click="router.push(`/tax-cases/${caseId}/refund-preliminary`)">Catat Pengajuan Pengembalian Pendahuluan</Button>
          <Button @click="viewCaseDetail" variant="secondary">View Case Detail</Button>
        </div>

        <!-- Completion Message (shown when submission complete but NOT continuing - ONLY for Decision Stages: 4, 7, 10) -->
        <div v-if="[4, 7, 10].includes(stageId) && submissionComplete && !formData.continue_to_next_stage" class="bg-amber-50 border-2 border-amber-200 rounded-lg p-4 space-y-2">
          <h3 class="font-semibold text-amber-900">✅ Stage {{ stageId }} Completed</h3>
          <p class="text-sm text-amber-800">
            You have completed this stage without proceeding to the next stage. This case will be paused here.
            <span v-if="stageId <= 10">You can create a KIAN (Internal Loss Recognition) request for any remaining loss amount.</span>
          </p>
          <Button @click="viewCaseDetail" variant="secondary" class="text-xs px-2 py-1.5">
            Back to Case Detail
          </Button>
        </div>
        
        <!-- Completion Message (shown for Stage 12 - Final stage) -->
        <div v-if="stageId === 12 && submissionComplete" class="bg-green-50 border-2 border-green-200 rounded-lg p-4 space-y-2">
          <h3 class="font-semibold text-green-900">✅ Workflow Completed</h3>
          <p class="text-sm text-green-800">
            Stage 12 (Supreme Court Decision) is the final stage of the main workflow. This case is now complete.
            Refund or KIAN processing can be accessed separately from the case dashboard.
          </p>
          <Button @click="viewCaseDetail" variant="secondary" class="text-xs px-2 py-1.5">
            Back to Case Detail
          </Button>
        </div>

        <!-- Main Form -->
        <div class="bg-white rounded-lg border border-gray-200">
          <div class="px-3 py-2 border-b border-gray-200">
            <h3 class="font-semibold text-base text-gray-900">{{ stageName }} - Information</h3>
            <p class="text-xs text-gray-600 mt-0.5">{{ stageDescription }}</p>
          </div>
          <div class="p-3">
            <div v-if="fieldsDisabled" class="mb-3 rounded border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-900">
              {{ Object.hasOwn(prefillData || {}, 'kianSubmissionStatus') ? 'KIAN submission details are read-only. Actions depend on the current server state and your permissions.' : 'This submitted stage is view-only. Request a Revision to propose changes.' }}
            </div>
            <form @submit.prevent="submitForm" class="space-y-2">
            
            <div v-if="exposure" class="p-3 bg-blue-50 rounded-lg text-sm">
              <p v-if="[7, 10, 12].includes(stageId)">Previous remaining exposure: {{ exposure.previousExposure ?? 'Unresolved' }}</p>
              <p>Remaining exposure after decision: {{ exposure.remainingExposure ?? 'Pending evaluation' }}</p>
              <p v-if="exposure.evaluationState === 'unresolved'" class="text-amber-800">Exposure unresolved: {{ exposure.evaluationReason }}</p>
              <p v-if="[7, 10, 12].includes(stageId)">Decision Amount is the value stated in the decision document, not exposure, recovery, Refund or KIAN amount.</p>
            </div>

            <!-- Dynamic Fields -->
            <div v-for="field in fields" :key="field.id" class="space-y-1">
              <p v-if="field.key === 'write_off_amount' && Object.hasOwn(prefillData || {}, 'kianSubmissionStatus')" class="text-sm text-gray-500">Amount intended to be recognized as a company expense; recorded for reference only.</p>
              <SptFilingMethod v-if="field.type === 'spt-method'"
                v-model="formData.spt_type" :position="formData.spt_position_type"
                :case-type="prefillData.case_type" :disabled="submissionComplete || fieldsDisabled" />
              <!-- Text Input -->
              <FormField
                v-if="field.type === 'text'"
                :label="field.label"
                type="text"
                v-model="formData[field.key]"
                :placeholder="field.placeholder"
                :required="field.required"
                :error="formErrors[field.key]"
                :disabled="field.readonly || submissionComplete || fieldsDisabled"
              />

              <!-- Number Input -->
              <FormField
                v-if="field.type === 'number'"
                :label="field.label"
                :type="(['tp_finding_total_amount', 'non_tp_finding_total_amount'].includes(field.key) || [7, 10, 12].includes(stageId) && field.key === 'decision_amount' || stageId === 11 && field.key === 'review_amount') ? 'text' : 'number'"
                :inputmode="(['tp_finding_total_amount', 'non_tp_finding_total_amount'].includes(field.key) || [7, 10, 12].includes(stageId) && field.key === 'decision_amount' || stageId === 11 && field.key === 'review_amount') ? 'decimal' : undefined"
                v-model="formData[field.key]"
                :placeholder="field.placeholder"
                :required="field.required"
                :error="formErrors[field.key]"
                :disabled="field.readonly || submissionComplete || fieldsDisabled"
                :decimal-places="field.decimalPlaces ?? field.decimal_places"
                :integer-only="field.integerOnly ?? field.integer_only ?? false"
                :allow-negative="field.allowNegative ?? field.allow_negative ?? false"
                :min="field.min ?? 0"
                :max="field.key === 'decision_amount' && [7, 10, 12].includes(stageId) ? undefined : field.max"
              />

              <!-- Email Input -->
              <FormField
                v-if="field.type === 'email'"
                :label="field.label"
                type="email"
                v-model="formData[field.key]"
                :placeholder="field.placeholder"
                :required="field.required"
                :error="formErrors[field.key]"
                :disabled="field.readonly || submissionComplete || fieldsDisabled"
              />

              <!-- Date Input -->
              <FormField
                v-if="field.type === 'date'"
                :label="field.label"
                type="date"
                v-model="formData[field.key]"
                :required="field.required"
                :error="formErrors[field.key]"
                :disabled="submissionComplete || fieldsDisabled"
              />

              <!-- Month Input -->
              <FormField
                v-if="field.type === 'month'"
                :label="field.label"
                type="month"
                v-model="formData[field.key]"
                :required="field.required"
                :error="formErrors[field.key]"
                :disabled="submissionComplete || fieldsDisabled"
              />

              <!-- Textarea -->
              <div v-if="field.type === 'textarea'">
                <label :for="field.key" class="block text-sm font-medium text-gray-700 mb-2">
                  {{ field.label }}
                  <span v-if="field.required" class="text-red-500">*</span>
                </label>
                <textarea
                  :id="field.key"
                  v-model="formData[field.key]"
                  :placeholder="field.placeholder"
                  :disabled="submissionComplete || fieldsDisabled"
                  rows="4"
                  class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed"
                />
                <div v-if="stageId === 3 && field.key === 'other_finding_notes'" class="mt-2 space-y-1">
                  <label for="other-findings-attachment" class="block text-sm font-medium text-gray-700 mb-1">Attachment for Notes for Other Findings (Optional)</label>
                  <DocumentUploadGuidance v-if="!submissionComplete && !fieldsDisabled" />
                  <input id="other-findings-attachment" type="file" accept=".doc,.docx,.xls,.xlsx,.xlsb,.xlsm"
                    :disabled="uploadProgress > 0 || supplementaryUploading || submissionComplete || fieldsDisabled"
                    @change="handleSupplementaryUpload"
                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-blue-50 file:text-blue-700 disabled:opacity-50" />
                  <p class="text-xs text-gray-500">DOC, DOCX, XLS, XLSX, XLSB, XLSM; maximum 10MB. {{ supplementaryUploading ? 'Uploading...' : '' }}</p>
                  <div v-for="file in supplementaryFiles" :key="file.id" class="flex items-center justify-between p-1.5 bg-gray-50 rounded border border-gray-200 text-xs">
                    <a href="#" @click.prevent="downloadDocument(file.id, file.name)" class="text-blue-700 truncate">{{ file.name }} ({{ file.size }} MB)</a>
                    <button v-if="!fieldsDisabled && !submissionComplete" type="button" @click="removeFile(file.id)" class="px-1.5 py-0.5 text-xs bg-red-50 text-red-700 rounded">Remove</button>
                  </div>
                </div>
                <p v-if="formErrors[field.key]" class="text-red-500 text-sm mt-1">
                  {{ formErrors[field.key] }}
                </p>
              </div>

              <!-- Select Dropdown -->
              <div v-if="field.type === 'select'">
                <label :for="field.key" class="block text-sm font-medium text-gray-700 mb-2">
                  {{ field.label }}
                  <span v-if="field.required" class="text-red-500">*</span>
                </label>
                <select
                  :id="field.key"
                  v-model="formData[field.key]"
                  :disabled="submissionComplete || fieldsDisabled"
                  class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100 disabled:text-gray-500 disabled:cursor-not-allowed"
                >
                  <option value="">-- Select {{ field.label }} --</option>
                  <option v-for="option in field.options" :key="option.value" :value="option.value">
                    {{ option.label }}
                  </option>
                </select>
                <p v-if="formErrors[field.key]" class="text-red-500 text-sm mt-1">
                  {{ formErrors[field.key] }}
                </p>
              </div>

              <!-- Radio Buttons -->
              <div v-if="field.type === 'radio'">
                <label class="block text-sm font-medium text-gray-700 mb-2">
                  {{ field.label }}
                  <span v-if="field.required" class="text-red-500">*</span>
                </label>
                <div class="space-y-2">
                  <div v-for="option in field.options" :key="option.value" class="flex items-center">
                    <input
                      :id="`${field.key}_${option.value}`"
                      :name="field.key"
                      type="radio"
                      :value="option.value"
                      v-model="formData[field.key]"
                      :disabled="submissionComplete || fieldsDisabled"
                      class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 disabled:opacity-50 disabled:cursor-not-allowed"
                    />
                    <label :for="`${field.key}_${option.value}`" class="ml-2 text-sm text-gray-700">
                      {{ option.label }}
                    </label>
                  </div>
                </div>
                <p v-if="formErrors[field.key]" class="text-red-500 text-sm mt-1">
                  {{ formErrors[field.key] }}
                </p>
              </div>

              <!-- Checkbox -->
              <div v-if="field.type === 'checkbox'">
                <div class="flex items-center">
                  <input
                    :id="field.key"
                    type="checkbox"
                    v-model="formData[field.key]"
                    :disabled="submissionComplete || fieldsDisabled"
                    class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-gray-300 rounded disabled:opacity-50 disabled:cursor-not-allowed"
                  />
                  <label :for="field.key" class="ml-2 text-sm text-gray-700">
                    {{ field.label }}
                  </label>
                </div>
              </div>
            </div>

            <!-- ⭐ DECISION ACTIONS COMPONENT - Stage 4 SKP -->
            <DecisionActions
              v-if="showSkpDecisionOptions && formData.skp_type"
              v-model="decisionActions"
              :currency-code="currencyCode"
              :error="formErrors.refund_amount"
              :available-amount="computedAvailableRefundAmount"
              :next-stage-name="`Objection (Stage 5)`"
              :disabled="submissionComplete || fieldsDisabled"
              @change="handleDecisionActionsChange"
            />

            <!-- ⭐ DECISION ACTIONS COMPONENT - Stage 7 Objection Decision -->
            <DecisionActions
              v-if="showObjectionDecisionOptions && formData.decision_type"
              v-model="decisionActions"
              :currency-code="currencyCode"
              :error="formErrors.refund_amount"
              :available-amount="computedAvailableRefundAmount"
              :next-stage-name="`Appeal (Stage 8)`"
              :disabled="submissionComplete || fieldsDisabled"
              @change="handleDecisionActionsChange"
            />

            <!-- ⭐ DECISION ACTIONS COMPONENT - Stage 10 Appeal Decision -->
            <DecisionActions
              v-if="showAppealDecisionOptions && formData.decision_type"
              v-model="decisionActions"
              :currency-code="currencyCode"
              :error="formErrors.refund_amount"
              :available-amount="computedAvailableRefundAmount"
              :next-stage-name="`Supreme Court (Stage 11)`"
              :disabled="submissionComplete || fieldsDisabled"
              @change="handleDecisionActionsChange"
            />

            <!-- Stage 12 is terminal: Refund is parallel and KIAN remains derived. -->
            <DecisionActions
              v-if="showSupremeCourtDecisionOptions && formData.decision_type"
              v-model="decisionActions"
              :currency-code="currencyCode"
              :error="formErrors.refund_amount"
              :available-amount="computedAvailableRefundAmount"
              next-stage-name=""
              :show-continue="false"
              :disabled="submissionComplete || fieldsDisabled"
              @change="handleDecisionActionsChange"
            />

            <!-- Document Upload Section -->
            <div class="border-t pt-2 mt-2">
              <h3 class="text-sm font-medium text-gray-900 mb-1">📎 Supporting Documents <span class="text-red-500">*</span></h3>
              
              <!-- Loading indicator -->
              <div v-if="loadingDocuments" class="flex items-center space-x-2 mb-1 text-gray-500">
                <div class="animate-spin h-3 w-3 border-2 border-gray-300 border-t-blue-500 rounded-full"></div>
                <span class="text-xs">Loading documents...</span>
              </div>

              <div class="space-y-1">
                <DocumentUploadGuidance v-if="!submissionComplete && !fieldsDisabled" />
                <input
                  type="file"
                  multiple
                  accept=".pdf"
                  @change="handleFileUpload"
                  :disabled="uploadProgress > 0 || supplementaryUploading || submissionComplete || fieldsDisabled"
                  class="block w-full text-sm text-gray-500
                    file:mr-4 file:py-2 file:px-4
                    file:rounded-lg file:border-0
                    file:text-sm file:font-medium
                    file:bg-blue-50 file:text-blue-700
                    hover:file:bg-blue-100
                    disabled:opacity-50 disabled:cursor-not-allowed"
                />
                
                <!-- Upload Progress Bar -->
                <div v-if="uploadProgress > 0" class="space-y-1">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-gray-700">Uploading...</span>
                    <span class="text-xs font-semibold text-blue-600">{{ uploadProgress }}%</span>
                  </div>
                  <div class="w-full bg-gray-200 rounded-full h-1 overflow-hidden">
                    <div 
                      class="bg-blue-500 h-full rounded-full transition-all duration-300"
                      :style="{ width: `${uploadProgress}%` }"
                    ></div>
                  </div>
                </div>
                
                <!-- Uploaded Files List (Click to view in PDF viewer) -->
                <div v-if="supportingFiles.length > 0" class="mt-1 space-y-0.5">
                  <p class="text-xs font-medium text-gray-700">{{ supportingFiles.length }} file(s):</p>
                  <div v-for="file in supportingFiles" :key="file.id" class="flex items-center justify-between p-1.5 bg-gray-50 rounded border border-gray-200 hover:bg-blue-50 cursor-pointer transition text-xs" @click="viewDocument(file.id, file.name)">
                    <div class="flex items-center space-x-1.5 flex-1 min-w-0">
                      <span class="text-base shrink-0">📄</span>
                      <div class="flex-1 min-w-0">
                        <p class="font-medium text-gray-900 truncate text-xs">{{ file.name }}</p>
                        <p class="text-xs text-gray-500">{{ file.size }} MB • <span :class="[
                          file.status === 'DRAFT' ? 'text-yellow-600 font-semibold' : 'text-green-600 font-semibold'
                        ]">{{ file.status }}</span></p>
                      </div>
                    </div>
                    <div class="flex items-center space-x-0.5 shrink-0 ml-1">
                      <!-- Remove button (only when current stage is not submitted and form not submitted) -->
                      <button
                        v-if="!fieldsDisabled && !submissionComplete"
                        type="button"
                        @click.stop="removeFile(file.id)"
                        class="px-1.5 py-0.5 text-xs bg-red-50 text-red-700 rounded hover:bg-red-100 transition whitespace-nowrap"
                        title="Remove document"
                      >
                        🗑️ Remove
                      </button>
                      
                      <!-- Lock icon (when current stage is submitted or form is submitted) -->
                      <span
                        v-else
                        class="px-1.5 py-0.5 text-xs bg-gray-100 text-gray-500 rounded cursor-not-allowed whitespace-nowrap"
                        title="Stage has been submitted - documents are locked"
                      >
                        🔒 Locked
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Submit Buttons -->
            <div class="flex gap-1 pt-2 border-t">
              <Button v-if="!fieldsDisabled" type="submit" variant="primary" :disabled="submitting || isLoading || supplementaryUploading || uploadProgress > 0 || submissionComplete" class="text-xs px-2 py-1.5">
                {{ submitting ? 'Submitting...' : 'Submit & Continue' }}
              </Button>
              <Button v-if="!fieldsDisabled" type="button" @click="saveDraft" variant="secondary" :disabled="submitting || isLoading || supplementaryUploading || uploadProgress > 0 || submissionComplete" class="text-xs px-2 py-1.5">
                Save as Draft
              </Button>
              <Button type="button" @click="viewCaseDetail" variant="secondary" :disabled="isLoading" class="text-xs px-2 py-1.5">
                {{ fieldsDisabled ? 'Back to Case Detail' : 'Cancel' }}
              </Button>
            </div>
            </form>
          </div>
        </div>

        <!-- Loading Spinner -->
        <LoadingSpinner v-if="submitting" message="Processing form..." />
      </div>
    </div>

    <!-- RIGHT SIDE: PDF Viewer (50%) -->
    <div class="w-1/2 bg-gray-100 flex flex-col border-l border-gray-300">
      <!-- PDF Viewer Header -->
      <div class="flex items-center justify-between p-2 bg-white border-b border-gray-300">
        <div class="flex-1">
          <p class="text-xs font-medium text-gray-700">
            <span v-if="selectedPdfId">📄 {{ selectedPdfName }}</span>
            <span v-else class="text-gray-500">No document selected</span>
          </p>
        </div>
        <button
          v-if="selectedPdfId"
          @click="closePdfViewer"
          class="px-2 py-1 text-xs text-gray-600 hover:bg-gray-100 rounded transition"
          title="Close"
        >
          ✕
        </button>
      </div>

      <!-- PDF Viewer Container -->
      <div class="flex-1 flex items-center justify-center overflow-hidden">
        <div v-if="selectedPdfId" class="w-full h-full">
          <iframe
            :src="pdfViewerUrl"
            class="w-full h-full border-none"
            title="PDF Viewer"
          ></iframe>
        </div>
        <div v-else class="text-center text-gray-400">
          <p class="text-base font-medium">📄</p>
          <p class="text-xs mt-1">Select a document from the left to view</p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import DocumentUploadGuidance from './DocumentUploadGuidance.vue'
import { session } from '../composables/useCurrentUser.js'
import { apiFetch as fetch, inspectUpload, prepareUpload } from '../composables/useSessionApi.js'

import { ref, reactive, onMounted, onUnmounted, watch, computed } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import Card from './Card.vue'
import Button from './Button.vue'
import FormField from './FormField.vue'
import Alert from './Alert.vue'
import Toast from './Toast.vue'
import LoadingSpinner from './LoadingSpinner.vue'
import ConfirmationDialog from './ConfirmationDialog.vue'
import DecisionActions from './DecisionActions.vue'
import { refundAmountError } from '../utils/refundPresentation.js'
import SptFilingMethod from './SptFilingMethod.vue'

const router = useRouter()
const route = useRoute()

// Props - passed from parent form component
const props = defineProps({
  workflowState: { type: Object, default: null },
  preliminaryRequestAvailable: { type: Boolean, default: false },
  exposure: { type: Object, default: null },
  stageName: {
    type: String,
    required: true
  },
  stageDescription: {
    type: String,
    required: true
  },
  stageId: {
    type: Number,
    required: true
  },
  caseId: {
    type: Number,
    required: true
  },
  caseNumber: {
    type: String,
    required: true
  },
  fields: {
    type: Array,
    required: true
  },
  apiEndpoint: {
    type: String,
    required: true
  },
  isReviewMode: {
    type: Boolean,
    default: false
  },
  isLoading: {
    type: Boolean,
    default: false
  },
  caseStatus: {
    type: Number,
    default: null
  },
  preFilledMessage: {
    type: String,
    default: null
  },
  nextStageId: {
    type: Number,
    default: null
  },
  prefillData: {
    type: Object,
    default: () => ({})
  },
  showDecisionOptions: {
    type: Boolean,
    default: false
  },
  currencyCode: { type: String, default: '' },
  availableAmount: {
    type: Number,
    default: 0
  },
  nextStageName: {
    type: String,
    default: 'Next Stage'
  }
})

const emit = defineEmits(['submit', 'saveDraft', 'update:formData'])

// Toast reference
const toastRef = ref(null)

// State
const submitting = ref(false)
const apiError = ref('')
const successMessage = ref('')
const submissionComplete = ref(false)

// ⭐ INITIALIZE formData dengan semua fields yang mungkin (untuk Vue reactivity)
const formData = reactive({
  // Common fields untuk semua stages
  create_refund: false,
  refund_amount: '',
  continue_to_next_stage: false,
  user_routing_choice: null,
  decision_type: null,
  next_action: null
})
const formErrors = reactive({})
const uploadedFiles = ref([])
const supplementaryType = 'sphp_other_findings_attachment'
const supplementaryUploading = ref(false)
const supplementaryFiles = computed(() => uploadedFiles.value.filter(file => file.documentType === supplementaryType))
const supportingFiles = computed(() => uploadedFiles.value.filter(file => file.documentType !== supplementaryType))
const loadingDocuments = ref(false)
const uploadProgress = ref(0)
const uploadingFiles = ref({}) // Track progress per file: { fileId: percentage }

// ⭐ DECISION ACTIONS STATE (for independent refund/continue actions)
const decisionActions = ref({
  createRefund: false,
  refundAmount: '',
  continueToNextStage: false
})

// ⭐ WATCHER: Sync decision actions to formData (one-way sync)
watch(
  () => decisionActions.value,
  (newActions) => {
    console.log('[StageForm WATCHER] TRIGGERED - newActions:', newActions)
    console.log('  Before sync:', { create_refund: formData.create_refund, continue_to_next_stage: formData.continue_to_next_stage })
    
    formData.create_refund = newActions.createRefund
    formData.refund_amount = newActions.refundAmount
    formData.continue_to_next_stage = newActions.continueToNextStage
    
    console.log('  After sync:', { create_refund: formData.create_refund, continue_to_next_stage: formData.continue_to_next_stage })
    console.log('[StageForm WATCHER] Decision actions synced to formData')
  },
  { deep: true, immediate: true }
)

// PDF Viewer state
const selectedPdfId = ref(null)
const selectedPdfName = ref('')
const pdfViewerUrl = ref('')

// Confirmation dialog state
const showConfirmDialog = ref(false)
const pendingFileId = ref(null)
const confirmDialogTitle = ref('Confirm')
const confirmDialogMessage = ref('')
const confirmDialogVariant = ref('default')
const pendingAction = ref(null) // 'submit' or 'draft'

// Compute next stage ID if not provided via props
const computedNextStageId = computed(() => {
  if (Object.hasOwn(props.prefillData || {}, 'kianSubmissionStatus')) return null
  const next = props.nextStageId || (props.stageId < 12 ? props.stageId + 1 : null)
  if (props.stageId === 4 && props.workflowState?.stages?.some(s => s.stage === 5 && s.reason === 'stage4_kian_not_submitted')) return null
  // Stage 1 uses the persisted server capability, including after submit/refresh.
  if (props.stageId === 1 && !props.workflowState?.stages?.some(s => s.stage === next && s.submittable)) return null
  return next
})

// Compute whether fields should be disabled based on case status
const fieldsDisabled = computed(() => {
  // ✅ NEW: Check KIAN submission status first (for KIAN branch actions)
  if (Object.hasOwn(props.prefillData || {}, 'kianSubmissionStatus')) {
    return props.isLoading || props.prefillData.kianSubmissionStatus !== 'draft'
      || props.prefillData.kianDraftActions?.save_draft !== true
      || props.prefillData.kianDraftActions?.submit !== true
  }
  
  // ✅ EXISTING: Check workflowHistories (for main workflow stages 1-12)
  // Only check workflowHistories if available (for main workflow stages)
  // For KIAN/branch stages, workflowHistories won't be passed, so fields remain editable
  if (!props.prefillData?.workflowHistories || !Array.isArray(props.prefillData.workflowHistories)) {
    return false
  }
  
  // Check if THIS STAGE has been submitted via workflow_history
  const isStageSubmitted = props.prefillData.workflowHistories.some(
    h => h.stage_id === props.stageId && (h.status === 'submitted' || h.status === 'approved')
  )
  return isStageSubmitted
})

// ⭐ Compute whether to show SKP decision options
const showSkpDecisionOptions = computed(() => {
  const shouldShow = props.showDecisionOptions && props.stageId === 4
  if (props.stageId === 4) {
    console.log(`[StageForm DEBUG] Stage 4 - showDecisionOptions=${props.showDecisionOptions}, stageId=${props.stageId}, result=${shouldShow}`)
  }
  return shouldShow
})

// ⭐ Compute whether to show Objection Decision options (Stage 7)
const showObjectionDecisionOptions = computed(() => {
  const shouldShow = props.showDecisionOptions && props.stageId === 7
  if (props.stageId === 7) {
    console.log(`[StageForm DEBUG] Stage 7 - showDecisionOptions=${props.showDecisionOptions}, stageId=${props.stageId}, formData.decision_type=${formData.decision_type}, result=${shouldShow}`)
  }
  return shouldShow
})

// ⭐ Compute whether to show Appeal Decision options (Stage 10)
const showAppealDecisionOptions = computed(() => {
  const shouldShow = props.showDecisionOptions && props.stageId === 10
  if (props.stageId === 10) {
    console.log(`[StageForm DEBUG] Stage 10 - showDecisionOptions=${props.showDecisionOptions}, stageId=${props.stageId}, formData.decision_type=${formData.decision_type}, result=${shouldShow}`)
  }
  return shouldShow
})

// ⭐ Compute whether to show Supreme Court Decision options (Stage 12)
const showSupremeCourtDecisionOptions = computed(() => {
  const shouldShow = props.showDecisionOptions && props.stageId === 12
  if (props.stageId === 12) {
    console.log(`[StageForm DEBUG] Stage 12 - showDecisionOptions=${props.showDecisionOptions}, stageId=${props.stageId}, formData.decision_type=${formData.decision_type}, result=${shouldShow}`)
  }
  return shouldShow
})

// ⭐ Helper function to format currency
const formattedDecisionAmount = (amount) => {
  if (!amount) return '0'
  return new Intl.NumberFormat('id-ID').format(amount)
}

// ⭐ Helper function to get SKP type label
const getSkpTypeLabel = (type) => {
  const labels = {
    'LB': 'SKP LB (Lebih Bayar - Overpayment)',
    'NIHIL': 'SKP NIHIL (Zero)',
    'KB': 'SKP KB (Kurang Bayar - Underpayment)'
  }
  return labels[type] || type
}

// ⭐ COMPUTED: Available refund amount for Stage 4 (disputed - skp_amount)
const computedAvailableRefundAmount = computed(() => {
  const disputed = props.availableAmount || 0
  const skpAmount = formData.skp_amount || 0
  return Math.max(0, disputed - skpAmount)
})

// ⭐ HANDLER: Process decision actions changes
const handleDecisionActionsChange = (actions) => {
  console.log('[StageForm] Decision actions changed:', actions)
  // Decision actions are already synced to formData via watcher
}
// ⭐ Helper function to get Appeal Decision label
const getAppealDecisionLabel = (decision) => {
  const labels = {
    'granted': 'Dikabulkan (Granted)',
    'partially_granted': 'Dikabulkan Sebagian (Partially Granted)',
    'rejected': 'Ditolak (Rejected)',
    // Legacy support
    'dikabulkan': 'Dikabulkan (Granted)',
    'dikabulkan_sebagian': 'Dikabulkan Sebagian (Partially Granted)',
    'ditolak': 'Ditolak (Rejected)'
  }
  return labels[decision] || decision
}

// ⭐ Helper function to get Supreme Court Decision label
const getSupremeCourtDecisionLabel = (decision) => {
  const labels = {
    'dikabulkan': 'Dikabulkan (Granted)',
    'dikabulkan_sebagian': 'Dikabulkan Sebagian (Partially Granted)',
    'ditolak': 'Ditolak (Rejected)'
  }
  return labels[decision] || decision
}

// ⭐ Helper function to get Next Action label (Stage 12)
const getNextActionLabel = (action) => {
  const labels = {
    'refund': 'Proceed to Refund (Stage 13)',
    'kian': 'Proceed to KIAN (Stage 16)'
  }
  return labels[action] || action
}

// Initialize form data from fields
onMounted(() => {
  // First, initialize all fields from props.fields
  props.fields.forEach(field => {
    // Priority: 1) prefillData dari parent, 2) field.value, 3) empty/default value
    if (props.prefillData && props.prefillData[field.key] !== undefined && props.prefillData[field.key] !== null) {
      formData[field.key] = props.prefillData[field.key]
    } else if (field.value !== undefined && field.value !== null) {
      formData[field.key] = field.value
    } else {
      // Set default value based on field type
      if (field.type === 'number') {
        formData[field.key] = ['tp_finding_total_amount', 'non_tp_finding_total_amount'].includes(field.key) ? null : 0
      } else if (field.type === 'checkbox') {
        formData[field.key] = false
      } else {
        formData[field.key] = ''
      }
    }
  })

  // ⭐ Also initialize decision-related fields that are NOT in props.fields
  // Stage 4: user_routing_choice
  if (props.prefillData?.user_routing_choice) {
    formData['user_routing_choice'] = props.prefillData.user_routing_choice
    console.log('[StageForm DEBUG] user_routing_choice prefilled:', formData['user_routing_choice'])
  }
  
  // Stage 12: next_action
  if (props.prefillData?.next_action) {
    formData['next_action'] = props.prefillData.next_action
    console.log('[StageForm DEBUG] next_action prefilled:', formData['next_action'])
  }

  // ⭐ SYNC DECISION CHECKBOXES from prefillData to decisionActions on mount
  if (props.prefillData?.create_refund !== undefined || props.prefillData?.continue_to_next_stage !== undefined) {
    decisionActions.value = {
      createRefund: props.prefillData?.create_refund ?? false,
      refundAmount: props.prefillData?.refund_amount ?? '',
      continueToNextStage: props.prefillData?.continue_to_next_stage ?? false
    }
    console.log('[StageForm MOUNT] Decision actions initialized from prefillData:', decisionActions.value)
  }

  // ⭐ INITIALIZE DECISION CHECKBOXES IN FORMDATA
  formData['create_refund'] = props.prefillData?.create_refund ?? false
  formData['refund_amount'] = props.prefillData?.refund_amount ?? ''
  formData['continue_to_next_stage'] = props.prefillData?.continue_to_next_stage ?? false
  console.log('[StageForm MOUNT] Initialized formData with decision values:', {
    create_refund: formData['create_refund'],
    refund_amount: formData['refund_amount'],
    continue_to_next_stage: formData['continue_to_next_stage']
  })

  // Show pre-filled notification as toast
  if (props.preFilledMessage && props.preFilledMessage.trim()) {
    toastRef.value?.addToast('Form Pre-filled', props.preFilledMessage, 'success', 5000)
  }

  // Fetch existing documents for this case and stage
  fetchDocuments()
})

// Re-initialize form data when fields or prefillData change
watch(() => [props.fields, props.prefillData], ([newFields, newPrefillData]) => {
  newFields.forEach(field => {
    if (newPrefillData && newPrefillData[field.key] !== undefined && newPrefillData[field.key] !== null) {
      formData[field.key] = newPrefillData[field.key]
    } else if (field.value !== undefined && field.value !== null) {
      formData[field.key] = field.value
    }
  })
  
  // ⭐ Also sync decision-related fields from prefillData if they exist but not in fields
  // Stage 4: user_routing_choice
  if (newPrefillData?.user_routing_choice) {
    formData['user_routing_choice'] = newPrefillData.user_routing_choice
    console.log('[StageForm WATCH] user_routing_choice updated:', formData['user_routing_choice'])
  }
  
  // Stage 12: next_action
  if (newPrefillData?.next_action) {
    formData['next_action'] = newPrefillData.next_action
    console.log('[StageForm WATCH] next_action updated:', formData['next_action'])
  }

  // ⭐ SYNC DECISION CHECKBOXES from prefillData to decisionActions
  if (newPrefillData?.create_refund !== undefined || newPrefillData?.continue_to_next_stage !== undefined) {
    decisionActions.value = {
      createRefund: newPrefillData?.create_refund ?? false,
      refundAmount: newPrefillData?.refund_amount ?? '',
      continueToNextStage: newPrefillData?.continue_to_next_stage ?? false
    }
    console.log('[StageForm WATCH] Decision actions synced from prefillData:', decisionActions.value)
  }
}, { deep: true })

const fetchDocuments = async () => {
  loadingDocuments.value = true
  uploadedFiles.value = []
  try {
    // ✅ NEW: If this is KIAN form (has kianSubmissionStatus), filter by KIAN documentable_type
    // Otherwise, fetch all documents for this stage (for main workflow stages)
    let documentEndpoint = `/api/documents?tax_case_id=${props.caseId}&stage_code=${props.stageId}&status=DRAFT,ACTIVE,ARCHIVED`
    
    if (props.prefillData?.kianSubmissionStatus) {
      // ✅ KIAN form: only fetch KIAN documents
      documentEndpoint += `&documentable_type=App%5CModels%5CKianSubmission`
      console.log('[StageForm] KIAN form detected - filtering documents by KIAN type')
    }
    
    const response = await fetch(documentEndpoint)
    
    if (!response.ok) {
      if (response.status === 403) {
        toastRef.value?.addToast('Access denied', 'You do not have permission to access these documents.', 'error', 4000)
      } else if (response.status === 404) {
        toastRef.value?.addToast('Not Found', 'Documents not found.', 'error', 4000)
      } else {
        toastRef.value?.addToast('Document Error', 'Failed to load documents. Please try again.', 'error', 4000)
      }
      return
    }

    const result = await response.json()
    
    if (result.data && Array.isArray(result.data)) {
      uploadedFiles.value = result.data.map(doc => ({
        id: doc.id,
        name: doc.original_filename,
        size: (doc.file_size / 1024 / 1024).toFixed(2), // Convert to MB
        uploadedAt: doc.uploaded_at,
        status: doc.status,
        documentType: doc.document_type,
        isUploaded: true
      }))
    }
  } catch (error) {
    console.error('Error fetching documents:', error)
    // Don't show error toast, silently fail
  } finally {
    loadingDocuments.value = false
  }
}

const handleSupplementaryUpload = async (event) => {
  const file = event.target.files?.[0]
  if (!file) return
  supplementaryUploading.value = true
  try {
    if (!/\.(doc|docx|xls|xlsx|xlsb|xlsm)$/i.test(file.name)) throw new Error('Only DOC, DOCX, XLS, XLSX, XLSB and XLSM files are allowed')
    if (file.size > 10 * 1024 * 1024) throw new Error('Maximum file size is 10MB')
    await uploadFile(file, supplementaryType)
    // Only a successful new attachment can prefill an empty note. Loading files never does.
    if (!String(formData.other_finding_notes || '').trim()) formData.other_finding_notes = 'As attched'
  } catch (error) {
    toastRef.value?.addToast('Upload Error', error.message, 'error', 5000)
  } finally {
    supplementaryUploading.value = false
    uploadProgress.value = 0
    event.target.value = ''
  }
}

const handleFileUpload = async (event) => {
  const files = event.target.files
  
  for (let file of files) {
    // Validate file type (PDF only)
    if (file.type !== 'application/pdf') {
      toastRef.value?.addToast('Invalid File Type', 'Only PDF files are allowed', 'error', 4000)
      continue
    }

    // Validate file size (max 10MB)
    const maxSize = 10 * 1024 * 1024 // 10MB
    if (file.size > maxSize) {
      toastRef.value?.addToast('File Too Large', 'Maximum file size is 10MB', 'error', 4000)
      continue
    }

    // Upload file via API
    try {
      await uploadFile(file)
    } catch (error) {
      uploadProgress.value = 0
      toastRef.value?.addToast('Upload Error', error.message, 'error', 5000)
    }
  }

  // Reset input
  event.target.value = ''
}

const uploadFile = async (file, documentType = 'supporting_document') => {
  return new Promise((resolve, reject) => {
    try {
      const formData = new FormData()
      formData.append('file', file)
      formData.append('tax_case_id', props.caseId)
      
      // ✅ NEW: Set documentable_type based on whether this is KIAN form or main workflow
      if (props.prefillData?.kianSubmissionStatus) {
        // KIAN form: use KianSubmission documentable_type
        formData.append('documentable_type', 'App\\Models\\KianSubmission')
        formData.append('documentable_id', 0)  // TODO: Get actual KianSubmission ID after it's created
        console.log('[StageForm] Uploading document for KIAN submission')
      } else {
        // Main workflow: use WorkflowHistory (existing behavior)
        formData.append('documentable_type', 'App\\Models\\WorkflowHistory')
        formData.append('documentable_id', props.stageId)
      }
      
      formData.append('stage_code', props.stageId.toString())
      formData.append('document_type', documentType)

      // Use XMLHttpRequest for progress tracking
      const xhr = new XMLHttpRequest()
      const uploadGeneration = session.state.generation
      const fileId = `${file.name}-${Date.now()}` // Temporary ID for progress tracking

      // IMPORTANT: Set up ALL event listeners BEFORE calling open()
      // Track upload progress
      xhr.upload.addEventListener('progress', (e) => {
        if (e.lengthComputable) {
          const percentComplete = Math.round((e.loaded / e.total) * 100)
          uploadingFiles.value[fileId] = percentComplete
          // Also update overall progress for the current file
          uploadProgress.value = percentComplete
        }
      })

      xhr.addEventListener('load', () => {
        try {
          inspectUpload(xhr, uploadGeneration)
          if (xhr.status >= 200 && xhr.status < 300) {
            const result = JSON.parse(xhr.responseText)

            // Add to uploaded files list with the document ID
            uploadedFiles.value.push({
              id: result.data.id,
              name: result.data.original_filename,
              size: (result.data.file_size / 1024 / 1024).toFixed(2), // MB
              uploadedAt: result.data.uploaded_at,
              documentType,
              status: result.data.status, // Include status (DRAFT)
              isUploaded: true // Mark as successfully uploaded
            })

            toastRef.value?.addToast('Success', `${result.data.original_filename} uploaded`, 'success', 3000)
            
            // Clean up
            delete uploadingFiles.value[fileId]
            uploadProgress.value = 0
            resolve(result)
          } else {
            try {
              const errorData = JSON.parse(xhr.responseText)
              reject(new Error(errorData.message || 'Upload failed'))
            } catch (parseError) {
              reject(new Error('Upload failed with status ' + xhr.status))
            }
          }
        } catch (error) {
          reject(error)
        }
      })

      xhr.addEventListener('error', () => {
        session.notify('Upload result unconfirmed because the connection failed. Check the document list before uploading again; it was not retried.')
        toastRef.value?.addToast('Upload Error', 'Network error during upload', 'error', 5000)
        delete uploadingFiles.value[fileId]
        uploadProgress.value = 0
        reject(new Error('Network error during upload'))
      })

      xhr.addEventListener('abort', () => {
        toastRef.value?.addToast('Upload Cancelled', 'Upload was cancelled', 'error', 3000)
        delete uploadingFiles.value[fileId]
        uploadProgress.value = 0
        reject(new Error('Upload cancelled'))
      })

      // NOW open the request
      xhr.open('POST', '/api/documents')
      xhr.withCredentials = true // Include cookies for session auth
      
      prepareUpload(xhr, '/api/documents', formData, uploadGeneration)
        .then(() => xhr.send(formData))
        .catch(error => {
          delete uploadingFiles.value[fileId]
          uploadProgress.value = 0
          toastRef.value?.addToast('Upload Error', error.message, 'error', 5000)
          reject(error)
        })
    } catch (error) {
      toastRef.value?.addToast('Upload Error', error.message, 'error', 5000)
      uploadProgress.value = 0
      reject(error)
    }
  })
}

const removeFile = async (fileId) => {
  try {
    // Find the file
    const file = uploadedFiles.value.find(f => f.id === fileId)
    
    // Single source of truth: Check workflow_histories to determine if case is closed
    // Documents can be deleted during all workflow stages (1-13)
    // Only prevent deletion if case_status > 16 (CLOSED status), which means no active workflow_history entry
    const hasActiveWorkflow = props.prefillData?.workflowHistories?.some(
      h => h.case_status_id && h.case_status_id <= 16
    ) ?? false
    
    // Allow deletion if case still has active workflow, OR if caseStatus indicates not closed
    const isCaseClosed = props.caseStatus && props.caseStatus > 16
    if (isCaseClosed && !hasActiveWorkflow) {
      toastRef.value?.addToast('Cannot Delete', 'Case is closed - documents cannot be modified', 'error', 3000)
      return
    }
    
    if (!file) {
      toastRef.value?.addToast('Not Found', 'Document not found', 'error', 3000)
      return
    }

    // Show confirmation dialog
    pendingFileId.value = fileId
    showConfirmDialog.value = true

  } catch (error) {
    toastRef.value?.addToast('Delete Error', error.message, 'error', 4000)
  }
}

const confirmDelete = async () => {
  if (!pendingFileId.value) return

  try {
    const fileId = pendingFileId.value
    const file = uploadedFiles.value.find(f => f.id === fileId)

    if (file && file.isUploaded) {

      // Delete from server
      const response = await fetch(`/api/documents/${fileId}`, {
        method: 'DELETE',
        credentials: 'include',
        headers: {
        }
      })

      if (!response.ok) {
        if (response.status === 403) {
          throw new Error('You do not have permission to access this document.')
        }
        if (response.status === 404) {
          throw new Error('Document not found.')
        }
        throw new Error('Failed to delete document. Please try again.')
      }
    }

    // Remove from UI
    uploadedFiles.value = uploadedFiles.value.filter(f => f.id !== fileId)
    toastRef.value?.addToast('Deleted', 'Document removed', 'success', 2000)

    // Close dialog
    showConfirmDialog.value = false
    pendingFileId.value = null

  } catch (error) {
    toastRef.value?.addToast('Delete Error', error.message, 'error', 4000)
    showConfirmDialog.value = false
    pendingFileId.value = null
  }
}

const cancelDelete = () => {
  showConfirmDialog.value = false
  pendingFileId.value = null
  pendingAction.value = null
}

const handleConfirm = async () => {
  if (pendingAction.value === 'submit') {
    await executeSubmitForm()
  } else if (pendingAction.value === 'draft') {
    await executeSaveDraft()
  } else if (pendingFileId.value) {
    // Delete file
    await confirmDelete()
    return // Don't reset state here as confirmDelete handles it
  }
  
  // Reset confirmation state
  showConfirmDialog.value = false
  pendingAction.value = null
}

const documentRequestError = (status) => {
  if (status === 403) return 'You do not have permission to access this document.'
  if (status === 404) return 'Document not found.'
  return 'Failed to load document. Please try again.'
}

const viewDocument = async (fileId, fileName) => {
  try {
    const response = await fetch(`/api/documents/${fileId}/view`, { credentials: 'include' })
    if (!response.ok) {
      toastRef.value?.addToast('Document Error', documentRequestError(response.status), 'error', 4000)
      return
    }

    closePdfViewer()
    selectedPdfId.value = fileId
    selectedPdfName.value = fileName
    pdfViewerUrl.value = URL.createObjectURL(await response.blob())
  } catch (error) {
    toastRef.value?.addToast('Document Error', 'Failed to load document. Please try again.', 'error', 4000)
  }
}

const downloadDocument = async (fileId, fileName) => {
  try {
    const response = await fetch(`/api/documents/${fileId}/download`, { credentials: 'include' })
    if (!response.ok) {
      toastRef.value?.addToast('Document Error', documentRequestError(response.status), 'error', 4000)
      return
    }

    const url = URL.createObjectURL(await response.blob())
    const link = document.createElement('a')
    link.href = url
    link.download = fileName || 'document'
    document.body.appendChild(link)
    link.click()
    document.body.removeChild(link)
    URL.revokeObjectURL(url)
  } catch (error) {
    toastRef.value?.addToast('Document Error', 'Failed to download document. Please try again.', 'error', 4000)
  }
}

onUnmounted(() => closePdfViewer())

const closePdfViewer = () => {
  if (pdfViewerUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(pdfViewerUrl.value)
  }
  selectedPdfId.value = null
  selectedPdfName.value = ''
  pdfViewerUrl.value = ''
}

const validateForm = (draft = false) => {
  // Clear errors
  Object.keys(formErrors).forEach(key => {
    delete formErrors[key]
  })

  let isValid = true
  if ([4, 7, 10, 12].includes(props.stageId)) {
    const error = refundAmountError(formData.refund_amount, !draft && formData.create_refund)
    if (error) { formErrors.refund_amount = error; isValid = false }
  }

  for (const key of ['tp_finding_total_amount', 'non_tp_finding_total_amount']) {
    const value = formData[key]
    if ([3, 4].includes(props.stageId) && value != null && value !== '' && !/^\d{1,13}(?:\.\d{1,2})?$/.test(String(value))) {
      formErrors[key] = 'Enter a nonnegative amount with at most 13 whole digits and two decimal places'
      isValid = false
    }
  }
  // Validate required fields
  props.fields.forEach(field => {
    // Skip validation for readonly fields
    if (field.readonly) {
      return
    }

    const value = formData[field.key]

    if (Object.hasOwn(props.prefillData || {}, 'kianSubmissionStatus') && ['loss_amount', 'write_off_amount'].includes(field.key) && value !== null && value !== undefined && value !== '') {
      if (typeof value !== 'string' || !/^\d+(?:\.\d{1,2})?$/.test(value) || value.split('.')[0].replace(/^0+/, '').length > 18) {
        formErrors[field.key] = field.key === 'write_off_amount'
          ? 'Enter a nonnegative Write Off Amount with at most 18 integer digits and two decimal places'
          : 'Enter the signed KIAN amount with at most two decimal places'
        isValid = false
      }
      return
    }

    if ([7, 10, 12].includes(props.stageId) && field.key === 'decision_amount' && value !== null && value !== undefined && value !== '') {
      if (!/^\d+(?:\.\d{1,2})?$/.test(String(value))) {
        formErrors[field.key] = 'Enter a nonnegative decision document amount with at most two decimal places'
        isValid = false
      }
      return
    }

    if (props.stageId === 11 && field.key === 'review_amount' && value !== null && value !== undefined && value !== '') {
      if (!/^\d{1,15}(?:\.\d{1,2})?$/.test(String(value))) {
        formErrors[field.key] = 'Enter a nonnegative Review Amount with at most 15 whole digits and two decimal places'
        isValid = false
      }
      return
    }

    // Check if required field is empty
    if (field.required && !(draft && [4, 7, 10, 12].includes(props.stageId) && !Object.hasOwn(props.prefillData || {}, 'kianSubmissionStatus'))) {
      if (value === null || value === undefined || value === '') {
        formErrors[field.key] = `${field.label} is required`
        isValid = false
        return
      }

      // Additional check for numbers - must be numeric and positive
      if (field.type === 'number') {
        const numValue = parseFloat(value)
        if (isNaN(numValue)) {
          formErrors[field.key] = `${field.label} must be a valid number`
          isValid = false
        } else if (numValue < 0) {
          formErrors[field.key] = `${field.label} cannot be negative`
          isValid = false
        }
      }

      // Check for select/dropdown - ensure option is selected
      if (field.type === 'select' && !value) {
        formErrors[field.key] = `${field.label} must be selected`
        isValid = false
      }
    }
  })

  return isValid
}

const submitForm = async () => {
  if (fieldsDisabled.value || submitting.value || props.isLoading) return
  if (!validateForm()) {
    // Validation errors are shown inline under each field, no need for toast
    return
  }

  // Validate that at least one document is uploaded
  if (supportingFiles.value.length === 0) {
    toastRef.value?.addToast('Missing Documents', 'Please upload at least one supporting document before submitting', 'error', 5000)
    return
  }

  // Show confirmation dialog
  const isKian = Object.hasOwn(props.prefillData || {}, 'kianSubmissionStatus')
  confirmDialogTitle.value = isKian ? 'Submit KIAN' : 'Submit & Continue to Next Stage'
  confirmDialogMessage.value = isKian ? 'Submit this stage’s KIAN? Submission details will become read-only. This does not advance the tax case.' : 'You are about to submit this form to the system. Your data will be saved and you will proceed to the next stage. This action cannot be undone.'
  confirmDialogVariant.value = 'default'
  pendingAction.value = 'submit'
  showConfirmDialog.value = true
}

const executeSubmitForm = async () => {
  if (fieldsDisabled.value || submitting.value || props.isLoading) return
  submitting.value = true
  apiError.value = ''
  successMessage.value = ''

  try {

    const payload = {
      ...formData,
      stage_id: props.stageId,
      case_id: props.caseId,
      action: 'submit',
      is_draft: false
    }
    if (props.stageId === 12) {
      delete payload.continue_to_next_stage
      delete payload.next_action
    }
    


    // Submit form to backend - use apiEndpoint prop if provided, otherwise use workflow endpoint
    const submitEndpoint = props.apiEndpoint || `/api/tax-cases/${props.caseId}/workflow/${props.stageId}`
    
    const response = await fetch(submitEndpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      credentials: 'include',
      body: JSON.stringify(payload)
    })

    if (!response.ok) {
      const errorData = await response.json().catch(() => ({}))
      throw new Error(errorData.message || `Failed to submit form (${response.status})`)
    }

    const result = await response.json()

    // Show success toast for submission
    toastRef.value?.addToast('Form Submitted', `Stage ${props.stageId} data submitted successfully.`, 'success', 5000)
    
    // Emit submit event to parent
    emit('submit', { stageId: props.stageId, data: formData })
    
    // Mark submission as complete and show continue button
    submitting.value = false
    submissionComplete.value = true
  } catch (error) {
    apiError.value = error.message
    toastRef.value?.addToast('Submission Error', error.message || 'Failed to submit form', 'error', 5000)
    submitting.value = false
  }
}

const continueToNextStage = () => {
  if (computedNextStageId.value) {
    router.push(`/tax-cases/${props.caseId}/workflow/${computedNextStageId.value}`)
  }
}

const viewCaseDetail = () => {
  router.push(`/tax-cases/${props.caseId}`)
}

const saveDraft = async () => {
  if (fieldsDisabled.value || submitting.value || props.isLoading) return
  // Validate form before saving draft
  if (!validateForm(true)) {
    // Validation errors are shown inline under each field, no need for toast
    return
  }

  // Show confirmation dialog
  confirmDialogTitle.value = 'Save as Draft'
  confirmDialogMessage.value = 'Your form will be saved as a draft. You can continue editing it anytime without needing to complete all required fields.'
  confirmDialogVariant.value = 'default'
  pendingAction.value = 'draft'
  showConfirmDialog.value = true
}

const executeSaveDraft = async () => {
  if (fieldsDisabled.value || submitting.value || props.isLoading) return
  submitting.value = true
  apiError.value = ''
  successMessage.value = ''

  try {

    const payload = {
      ...formData,
      stage_id: props.stageId,
      case_id: props.caseId,
      action: 'draft',
      is_draft: true
    }
    if (props.stageId === 12) {
      delete payload.continue_to_next_stage
      delete payload.next_action
    }
    
    // DEBUG: Log the request payload
    // console.log('📤 Sending DRAFT request with payload:', payload)

    // Save draft to backend - use apiEndpoint prop if provided, otherwise use workflow endpoint
    const draftEndpoint = props.apiEndpoint || `/api/tax-cases/${props.caseId}/workflow/${props.stageId}`
    
    const response = await fetch(draftEndpoint, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      credentials: 'include',
      body: JSON.stringify(payload)
    })

    if (!response.ok) {
      const errorData = await response.json().catch(() => ({}))
      throw new Error(errorData.message || `Failed to save draft (${response.status})`)
    }

    const result = await response.json()
    
    toastRef.value?.addToast('Draft Saved', 'Draft saved. You can continue editing later.', 'success', 4000)
    emit('saveDraft', { stageId: props.stageId, data: formData })
  } catch (error) {
    apiError.value = error.message
    toastRef.value?.addToast('Save Draft Error', error.message || 'Failed to save draft', 'error', 5000)
  } finally {
    submitting.value = false
  }
}

// ⭐ DEBUG: Watch skp_type changes for Stage 4
if (props.stageId === 4) {
  watch(() => formData.skp_type, (newVal, oldVal) => {
    console.log(`[StageForm DEBUG] Stage 4 - skp_type changed from "${oldVal}" to "${newVal}"`)
    console.log(`[StageForm DEBUG] formData.skp_type current value:`, formData.skp_type)
  }, { deep: true })
}

</script>
