<script setup>
import ProjectForm from './ProjectForm.vue';

// The "Add project" dialog. Create-only: an existing project is edited on its
// Settings page, not here.
const emit = defineEmits(['created', 'close']);

function onCreated(project) {
    emit('created', project);
    emit('close');
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Add project">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Add project</h3>

            <ProjectForm :project="null" @created="onCreated" @cancel="emit('close')" />
        </div>
    </div>
</template>
