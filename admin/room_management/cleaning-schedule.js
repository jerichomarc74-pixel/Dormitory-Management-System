(() => {
  const box = document.getElementById('scheduleForm');
  const form = document.getElementById('scheduleFormSubmit');
  const msg = document.getElementById('scheduleMsg');
  const roomSelect = document.getElementById('schedRoom');
  let roomsLoaded = false;

  async function loadRooms() {
    if (!roomSelect) return;
    const res = await fetch('room_management.php?action=list', { cache: 'no-store' });
    const data = await res.json();
    if (!data.success) throw new Error(data.message || 'Could not load rooms');

    const current = roomSelect.value;
    roomSelect.replaceChildren(new Option('Select a room', ''));
    (data.rooms || []).forEach((room) => {
      const label = 'Floor ' + room.floor_number + ' - ' + room.room_name;
      roomSelect.add(new Option(label, room.room_id));
    });
    if (current) roomSelect.value = current;
    roomsLoaded = true;
  }

  document.getElementById('addScheduleBtn').addEventListener('click', async () => {
    box.hidden = false;
    box.style.display = 'block'; // overrides CSS that hides .add-form
    box.scrollIntoView({ block: 'nearest' });
    msg.textContent = '';

    if (!roomsLoaded) {
      try {
        await loadRooms();
      } catch {
        msg.textContent = 'Could not load the room list.';
      }
    }
  });

  document.getElementById('cancelSchedule').addEventListener('click', () => {
    form.reset();
    box.hidden = true;
    box.style.display = 'none';
  });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const save = form.querySelector('[type="submit"]');
    save.disabled = true;
    msg.textContent = 'Saving...';

    try {
      const res = await fetch('add_cleaning_schedule.php', {
        method: 'POST',
        body: new FormData(form)
      });
      const data = await res.json();
      msg.textContent = data.message;
      if (data.success) form.reset();
    } catch {
      msg.textContent = 'Could not reach the server. Please try again.';
    } finally {
      save.disabled = false;
    }
  });
})();