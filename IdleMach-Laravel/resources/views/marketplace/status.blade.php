<span class="status-badge {{ $machine->operational_status === 'active' ? 'status-available' : 'status-neutral' }}">
  {{ ucfirst($machine->operational_status) }}
</span>
