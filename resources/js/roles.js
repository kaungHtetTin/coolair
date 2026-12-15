export const isOffice=user=>['superadmin','admin','office_staff'].includes(user.role);
export const isManager=user=>['superadmin','admin'].includes(user.role);
export const isSuperadmin=user=>user.role==='superadmin';
export const canPrepareDocuments=user=>['superadmin','admin','technician'].includes(user.role);
export const canAccessPage=(user,page)=>{
  if(['catalog','rates','packages','users','settings','reports'].includes(page))return isManager(user);
  if(['payments','payment','ledger'].includes(page))return isOffice(user);
  if(['new','edit','convert'].includes(page))return canPrepareDocuments(user);
  return true;
};
export const roleLabel=role=>({superadmin:'Superadmin',admin:'Admin',technician:'Technician',office_staff:'Office Staff'})[role]||role;

export const roleDescriptions={
  superadmin:'All permissions, including delete, void, reverse, disable, archive, and document replacement.',
  admin:'All operations except delete, void, reverse, disable, archive, and document replacement. Superadmin accounts are protected.',
  office_staff:'Collections, deposit allocation, and income and expense entry. Related jobs and invoices are read only.',
  technician:'Create and issue quotations, preliminary invoices, and final invoices for created or assigned jobs. No finance or management access.',
};
