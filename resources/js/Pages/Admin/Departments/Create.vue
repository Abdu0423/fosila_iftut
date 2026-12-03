<template>
  <Layout role="admin">
    <v-container fluid class="pa-6">
      <div class="d-flex justify-space-between align-center mb-6">
        <div>
          <h1 class="text-h4 font-weight-bold mb-2">Новая кафедра</h1>
          <p class="text-body-1 text-medium-emphasis">Название, код и факультет</p>
        </div>
        <v-btn variant="outlined" prepend-icon="mdi-arrow-left" @click="router.visit('/admin/departments')">
          Назад
        </v-btn>
      </div>

      <v-row justify="center">
        <v-col cols="12" md="10" lg="8">
          <v-card>
            <v-card-text class="pa-6">
              <v-form @submit.prevent="submit">
                <DepartmentFields :form="form" :faculties="faculties" :users="users" />
                <div class="d-flex justify-end ga-3">
                  <v-btn variant="outlined" @click="router.visit('/admin/departments')">Отмена</v-btn>
                  <v-btn type="submit" color="primary" :loading="form.processing">Сохранить</v-btn>
                </div>
              </v-form>
            </v-card-text>
          </v-card>
        </v-col>
      </v-row>
    </v-container>
  </Layout>
</template>

<script setup lang="ts">
import { useForm, router } from '@/compat/inertia'
import Layout from '../../Layout.vue'
import DepartmentFields from './DepartmentFields.vue'

defineProps({
  faculties: { type: Array, default: () => [] },
  users: { type: Array, default: () => [] },
})

const form = useForm({
  name: '',
  short_name: '',
  code: '',
  faculty_id: null,
  user_id: null,
  description: '',
  is_active: true,
})

const submit = () => {
  form.post('/admin/departments')
}
</script>
