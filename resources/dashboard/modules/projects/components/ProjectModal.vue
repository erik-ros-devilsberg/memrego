<script setup>
import ProjectForm from './ProjectForm.vue';
import PopUp from '../../../shared/components/PopUp.vue';

// The "Add project" dialog. Create-only: an existing project is edited on its
// Settings page, not here.
const emit = defineEmits(['created', 'close']);

function onCreated(project) {
    emit('created', project);
    emit('close');
}
</script>

<template>
    <PopUp title="Add project" @close="emit('close')">
        <ProjectForm :project="null" @created="onCreated" @cancel="emit('close')" />
    </PopUp>
</template>
